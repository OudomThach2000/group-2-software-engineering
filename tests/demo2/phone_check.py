"""
Demo 2 phone check (9.2 and 9.6; NFR1 and NFR5), in a real browser with Playwright.
Added by Pichponleur Pen for Version.2 (#30).

    pip install playwright && python3 -m playwright install chromium
    php tests/demo2/sample_issues.php                     once, on a copy of the data
    php -S localhost:8000 -t app/public                    in a second terminal, or use XAMPP
    python3 tests/demo2/phone_check.py [http://localhost:8000]

Each main page is opened in Chromium on a 320 x 640 screen, the narrowest width in the usability
goal of docs/quality-plan.md, over an emulated 3G line (750 kbit/s down, 250 kbit/s up, 100 ms
latency) with an empty cache. For each page it prints the load time, from the start of the
navigation to the load event (NFR5: under 3 s), whether the page scrolls sideways (NFR1: it must
not), and the lowest contrast between visible text and its background (NFR1: at least 4.5:1).
It then follows the report flow as a resident would (home, report form, confirmation) and counts
its screens (NFR1: at most 3). The worker and supervisor pages use a session made by
tests/demo2/session.php, so no password is typed or printed.
"""
import json
import os
import subprocess
import sys

from playwright.sync_api import sync_playwright

BASE = next((a.rstrip("/") for a in sys.argv[1:] if a.startswith("http")), "http://localhost:8000")
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
THREE_G = {"offline": False, "latency": 100, "downloadThroughput": 750000 / 8, "uploadThroughput": 250000 / 8}
LOAD_LIMIT_MS = 3000
CONTRAST_MIN = 4.5

# The lowest contrast ratio (WCAG 2) between the visible text of an element and the first
# background colour behind it, and the element where it was found.
LOWEST_CONTRAST_JS = """() => {
  const rgb = c => (c.match(/[\\d.]+/g) || []).map(Number);
  const lum = ([r, g, b]) => [r, g, b].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; })
                                     .reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
  const background = el => {
    for (; el; el = el.parentElement) {
      const c = rgb(getComputedStyle(el).backgroundColor);
      if (c.length === 3 || (c.length === 4 && c[3] > 0)) return c.slice(0, 3);
    }
    return [255, 255, 255];
  };
  let lowest = {ratio: 21, where: ''};
  for (const el of document.querySelectorAll('body *')) {
    const text = [...el.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent.trim()).join('');
    const box = el.getBoundingClientRect();
    if (!text || box.width === 0 || box.height === 0 || getComputedStyle(el).visibility === 'hidden') continue;
    const [a, b] = [lum(rgb(getComputedStyle(el).color).slice(0, 3)), lum(background(el))];
    const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    if (ratio < lowest.ratio) lowest = {ratio, where: el.tagName.toLowerCase() + (el.className ? '.' + el.className : '') + ' "' + text.slice(0, 30) + '"'};
  }
  return lowest;
}"""


def session_cookie(role):
    """A logged-in session for the Demo 2 supervisor or worker, from tests/demo2/session.php."""
    out = subprocess.run(["php", os.path.join(ROOT, "tests", "demo2", "session.php"), BASE, role],
                         check=True, capture_output=True, text=True).stdout
    cookie = json.loads(out)
    return {"name": cookie["name"], "value": cookie["value"], "url": BASE}


def sample_reference():
    """The tracking reference of the sample issue with the longest history."""
    php = ("require 'tests/demo2/common.php'; echo db()->query(\"SELECT i.tracking_ref FROM issues i "
           "JOIN status_history h ON h.issue_id = i.id WHERE i.description LIKE '\" . DEMO2_MARK . \"%' "
           "GROUP BY i.id ORDER BY COUNT(*) DESC, i.id DESC LIMIT 1\")->fetchColumn();")
    return subprocess.run(["php", "-r", php], cwd=ROOT, check=True, capture_output=True, text=True).stdout.strip()


def phone_page(browser, cookie=None):
    """A new phone sized tab on the emulated 3G line, with an empty cache."""
    context = browser.new_context(viewport={"width": 320, "height": 640}, is_mobile=True, has_touch=True)
    if cookie:
        context.add_cookies([cookie])
    page = context.new_page()
    cdp = context.new_cdp_session(page)
    cdp.send("Network.enable")
    cdp.send("Network.setCacheDisabled", {"cacheDisabled": True})
    cdp.send("Network.emulateNetworkConditions", THREE_G)
    return page


def main():
    ref = sample_reference()
    pages = [
        ("Home", "/index.php", None),
        ("Report form (UC1)", "/submit.php", None),
        ("Tracking (UC2)", "/track.php?ref=" + ref, None),
        ("Log in (UC6)", "/login.php", None),
        ("Field worker queue (UC4)", "/staff/issues.php", "worker"),
        ("Triage (UC3)", "/supervisor/triage.php", "supervisor"),
        ("Dashboard (UC5)", "/supervisor/dashboard.php", "supervisor"),
    ]
    all_met = True
    with sync_playwright() as p:
        browser = p.chromium.launch()
        cookies = {role: session_cookie(role) for role in ("worker", "supervisor")}
        print(f"Phone check at {BASE}: 320 x 640 screen, 3G at 750 kbit/s with 100 ms latency, empty cache.\n")
        print(f"{'Page':26} {'load':>8} {'sideways':>9} {'contrast':>9}  NFR1 and NFR5   lowest contrast at")
        for name, path, role in pages:
            page = phone_page(browser, cookies.get(role))
            page.goto(BASE + path, wait_until="load")
            if not page.url.endswith(path):
                print(f"{name:26} redirected to {page.url}")
                all_met = False
                continue
            load_ms = page.evaluate("performance.getEntriesByType('navigation')[0].loadEventEnd")
            sideways = page.evaluate("document.documentElement.scrollWidth > window.innerWidth")
            contrast = page.evaluate(LOWEST_CONTRAST_JS)
            met = load_ms < LOAD_LIMIT_MS and not sideways and contrast["ratio"] >= CONTRAST_MIN
            all_met = all_met and met
            print(f"{name:26} {load_ms / 1000:6.2f} s {'yes' if sideways else 'no':>9} {contrast['ratio']:8.1f}:1  "
                  f"{'met' if met else 'NOT met':14} {contrast['where']}")
            page.context.close()

        # The report flow of a first time resident: home, then the report form, then the confirmation.
        page = phone_page(browser)
        screens = []
        page.on("framenavigated", lambda frame: screens.append(frame.url) if frame == page.main_frame else None)
        page.goto(BASE + "/index.php")
        page.click("a[href='/submit.php']")
        page.wait_for_load_state("load")
        page.select_option("select[name=category_id]", index=1)
        page.fill("textarea[name=description]", "Phone check: streetlight not working.")
        page.fill("input[name=location_text]", "Phone check street")
        page.click("form button[type=submit]")
        page.wait_for_load_state("load")
        reference = page.text_content("p.ref strong") or ""
        flow_met = reference.startswith("CIR-") and len(screens) <= 3
        all_met = all_met and flow_met
        print(f"\nReport flow: {len(screens)} screens ({' > '.join(s.replace(BASE, '') for s in screens)}), "
              f"reference {reference or 'none'}: {'met' if flow_met else 'NOT met'} (NFR1: at most 3 screens)")
        browser.close()

    print("Every check is met." if all_met else "At least one check is not met.")
    sys.exit(0 if all_met else 1)


if __name__ == "__main__":
    main()
