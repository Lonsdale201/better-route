"""Exercise the native shopper flow with Better Route loaded in a disposable Woo store."""
import json
import sys
from http.cookiejar import CookieJar
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, Request, build_opener, urlopen

base, woo, product = sys.argv[1:]
product = int(product)


def request(path, method="GET", body=None, headers=None, query=None, opener=urlopen):
    url = base + "/?" + urlencode({"rest_route": "/wc/store/v1/" + path, **(query or {})})
    payload = json.dumps(body).encode() if body is not None else None
    with opener(Request(url, data=payload, method=method, headers={
        "Content-Type": "application/json", **(headers or {})
    }), timeout=45) as result:
        raw = result.read()
        return (json.loads(raw) if raw else None), result.headers


catalog, _ = request("products", query={"include": str(product)})
assert [row["id"] for row in catalog] == [product]
cart, headers = request("cart")
assert cart["items"] == [] and headers["Nonce"] and headers["Cart-Token"]
assert cart["extensions"]["br-smoke-read"] == {"enabled": True}
token = {"Cart-Token": headers["Cart-Token"]}
origin = "https://shopper.example"
_, preflight = request("cart/add-item", "OPTIONS", headers={
    "Origin": origin, "Access-Control-Request-Method": "POST",
    "Access-Control-Request-Headers": "Cart-Token, Content-Type"
})
assert preflight["Access-Control-Allow-Origin"] == origin
assert "cart-token" in preflight["Access-Control-Allow-Headers"].lower()
_, cors = request("cart", headers={**token, "Origin": origin})
assert cors["Access-Control-Allow-Origin"] == origin
assert "cart-token" in cors["Access-Control-Expose-Headers"].lower()
if tuple(map(int, woo.split("."))) >= (11, 3, 1):
    assert not cors.get("Access-Control-Allow-Credentials")

cart, _ = request("cart/add-item", "POST", {"id": product, "quantity": 1}, token)
assert [(row["id"], row["quantity"]) for row in cart["items"]] == [(product, 1)]
key = cart["items"][0]["key"]
cart, _ = request("cart/update-item", "POST", {"key": key, "quantity": 2}, token)
assert cart["items"][0]["quantity"] == 2
other, _ = request("cart")
assert not other["items"]
assert other["extensions"]["br-smoke"]["gift"] is False
reset, _ = request("cart/extensions", "POST", {"namespace": "br-smoke"}, token)
assert reset["extensions"]["br-smoke"]["gift"] is False
updated, _ = request("cart/extensions", "POST", {"namespace": "br-smoke", "data": {"gift": True}}, token)
assert updated["extensions"]["br-smoke"]["gift"] is True
browser = build_opener(HTTPCookieProcessor(CookieJar())).open
_, session_headers = request("cart", opener=browser)
separate, _ = request("cart/add-item", "POST", {"id": product, "quantity": 1},
                      {"Nonce": session_headers["Nonce"]}, opener=browser)
assert separate["items"][0]["quantity"] == 1
restored, _ = request("cart", headers=token)
assert restored["items"][0]["quantity"] == 2
assert restored["extensions"]["br-smoke"]["gift"] is True

draft, _ = request("checkout", headers=token)
assert not draft["order_id"], "Fresh checkout should defer order creation"
address = {"first_name": "Test", "last_name": "Shopper", "address_1": "1 Main Street",
           "city": "Los Angeles", "state": "CA", "postcode": "90001", "country": "US",
           "email": "shopper@example.invalid"}
order, _ = request("checkout", "POST", {"billing_address": address}, token)
assert order["order_id"] > 0 and order["payment_result"]["payment_status"] == "success"
receipt, _ = request(f"order/{order['order_id']}", query={
    "key": order["order_key"], "billing_email": address["email"]
})
assert receipt["id"] == order["order_id"] and receipt["items"][0]["quantity"] == 2
print(f"PASS native Store API WooCommerce {woo}, order {order['order_id']} (free virtual fixture)")
