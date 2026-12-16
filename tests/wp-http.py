"""Isolated running WordPress HTTP smoke check, no real site data."""
import urllib.request
import urllib.parse
import urllib.error
import http.cookiejar
import html
import json
import re
import sys
base = sys.argv[1].rstrip("/")
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(url, data=None):
    if data is not None:
        data = urllib.parse.urlencode(data).encode()
    return opener.open(urllib.request.Request(url, data=data), timeout=15).read().decode("utf-8", errors="replace")
front = request(base + "/")
assert "assets/admin/admin.js" not in front and "wphogkit-root" not in front, "Admin assets in frontend"
request(base + "/wp-login.php")
request(base + "/wp-login.php", {"log":"hogkit-admin","pwd":"hogkit-test-only-2026","wp-submit":"Log In","redirect_to":base+"/wp-admin/","testcookie":"1"})
url = base+"/wp-admin/admin.php?page=wp-hogkit&view=settings"
settings = request(url)
match = re.search(r'id="wphogkit-root"[^>]+data-config="([^"]+)"',settings)
assert match, "No authenticated HogKit shell"
config = json.loads(html.unescape(match.group(1)))
assert config["view"] == "settings" and config["appearance"] == "dark"
assert config["storage"]["cache_bytes"] == 2000000
assert len(config["products"]) == 21 and len(config["productGroups"]) == 6 and config["enabledCount"] == 0
assert len({product["id"] for product in config["products"]}) == 21
assert all(product["implementation"] == "planned" and product["intent"] == "disabled" and product["collection"] == "off" and product["adminRuntime"] == "inactive" for product in config["products"])
assert "assets/admin/admin.js" in settings
ordinary = request(base+"/wp-admin/index.php")
assert "assets/admin/admin.js" not in ordinary, "HogKit assets on unrelated admin screen"
try:
    request(base+"/wp-admin/admin-post.php",{"action":"wphogkit_save_appearance","appearance":"light","return_view":"settings","_wpnonce":"invalid"})
except urllib.error.HTTPError as error:
    assert error.code == 403
else:
    raise AssertionError("Invalid nonce accepted")
updated = request(base+"/wp-admin/admin-post.php",{"action":"wphogkit_save_appearance","appearance":"light","return_view":"settings","_wpnonce":config["nonce"]})
match = re.search(r'id="wphogkit-root"[^>]+data-config="([^"]+)"',updated)
assert match and json.loads(html.unescape(match.group(1)))["appearance"] == "light"
print("PASS: actual frontend/admin route scoping, authorized mount, appearance POST & invalid nonce rejection.")
# A fresh editor session may not access the dashboard or persist admin preferences.
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
request(base + "/wp-login.php")
request(base + "/wp-login.php", {"log":"hogkit-editor","pwd":"editor-test-only-2026","wp-submit":"Log In","redirect_to":base+"/wp-admin/","testcookie":"1"})
try:
    denied = request(url)
    assert 'id="wphogkit-root"' not in denied, "Unauthorized role received dashboard"
except urllib.error.HTTPError as error:
    assert error.code in (403, 401), f"Unexpected response {error.code}"
try:
    request(base+"/wp-admin/admin-post.php",{"action":"wphogkit_save_appearance","appearance":"dark","return_view":"overview","_wpnonce":config["nonce"]})
except urllib.error.HTTPError as error:
    assert error.code == 403
else:
    raise AssertionError("Unauthorized role accepted")
print("PASS: role-scoped dashboard and preference action.")
