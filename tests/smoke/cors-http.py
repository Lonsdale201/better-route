"""Verify the CORS contract over HTTP against the disposable cors-server.php."""
import json
import sys
import time
from urllib.request import Request, urlopen

base, version = sys.argv[1:]
modern = tuple(map(int, version.split(".")[:2])) >= (7, 2)


def request(verb, path, client=None, preflight=None):
    headers = {}
    if client:
        headers["Origin"] = f"https://{client}.example"
    if preflight:
        headers["Access-Control-Request-Method"] = preflight
    with urlopen(Request(base + path, headers=headers, method=verb), timeout=15) as result:
        assert result.headers["X-Fixture-Core"] == version
        return result.status, result.headers


for attempt in range(50):
    try:
        with urlopen(base + "/ready", timeout=1) as ready:
            assert ready.read() == b"ready"
        break
    except OSError:
        if attempt == 49:
            raise
        time.sleep(0.1)

for verb, client, preflight, methods in [
    ("GET", "reader", None, "GET, OPTIONS"),
    ("HEAD", "reader", None, "GET, OPTIONS"),
    ("POST", "writer", None, "POST, OPTIONS"),
    ("OPTIONS", "writer", "POST", "POST, OPTIONS"),
    ("OPTIONS", "reader", "GET", "GET, OPTIONS"),
]:
    status, headers = request(verb, "/item", client, preflight)
    assert status == (204 if preflight else 200), (verb, status)
    assert headers.get_all("Access-Control-Allow-Origin") == [f"https://{client}.example"]
    assert headers.get_all("Access-Control-Allow-Methods") == [methods], (verb, headers)

for mode, filtered in [("narrow", "GET"), ("explicit", "GET"), ("empty", None), ("expand", "GET, OPTIONS")]:
    for verb in ["GET", "OPTIONS"]:
        _, headers = request(verb, f"/item?policy={mode}", "reader", "GET" if verb == "OPTIONS" else None)
        expected = filtered if modern else "GET, OPTIONS"
        assert headers.get("Access-Control-Allow-Methods") == expected, (verb, mode, headers)
        assert headers.get("X-Fixture-Filter-Calls") == ("1" if modern else None)

_, headers = request("GET", "/item")
assert "Access-Control-Allow-Origin" not in headers
vary = ",".join(headers.get_all("Vary", [])).lower().split(",")
assert {"origin", "accept-language"} <= {token.strip() for token in vary}
status, headers = request("OPTIONS", "/manual", "writer", "POST")
assert status == 204 and headers["Access-Control-Allow-Methods"] == "POST, HEAD"
_, headers = request("POST", "/manual", "writer")
assert headers.get_all("Access-Control-Allow-Methods") == ["POST, HEAD"]
_, headers = request("POST", "/manual?_envelope=1", "writer")
assert headers.get_all("Access-Control-Allow-Methods") == ["POST, HEAD"]
_, headers = request("GET", "/plain?policy=expand", "reader")
assert "DELETE" in headers["Access-Control-Allow-Methods"]
with urlopen(base + "/plain?_fields=ok", timeout=15) as result:
    assert json.load(result) == {"ok": True}
for path, client in [("/overlap/fixed", "reader"), ("/overlap/other", "writer"), ("/legacy", "reader")]:
    for verb in ["GET", "OPTIONS"]:
        status, headers = request(verb, path, client, "GET" if verb == "OPTIONS" else None)
        assert status == (204 if verb == "OPTIONS" else 200)
        assert headers.get_all("Access-Control-Allow-Origin") == [f"https://{client}.example"]
        assert headers.get_all("Access-Control-Allow-Methods") == ["GET, OPTIONS"]

for verb in ["GET", "OPTIONS"]:
    _, headers = request(verb, "/mixed/fixed?policy=expand", "reader", "GET" if verb == "OPTIONS" else None)
    assert "DELETE" in headers["Access-Control-Allow-Methods"], (verb, headers)
def response(path, method="GET"):
    with urlopen(Request(base + path, method=method), timeout=15) as result:
        return json.load(result)


for verb, extra in [("GET", modern), ("POST", False)]:
    filtered = response("/processing?_fields=ok", verb)
    assert filtered["ok"] is True and ("extra" in filtered) == extra, (version, verb, filtered)
for path, verb, links, embed in [
    ("/default-links", "GET", True, True),
    ("/processing", "GET", not modern, not modern),
    ("/processing", "POST", True, not modern),
    ("/no-links", "GET", not modern, not modern),
]:
    payload = response(path + "?_embed=related", verb)
    assert ("_links" in payload, "_embedded" in payload) == (links, embed), (version, path, verb, payload)
print(f"PASS CORS and data processing HTTP contracts on WordPress {version}")
