"""Responsive and interaction checks for synthetic production-view renders."""
import sys
import base64
from email import policy
from email.parser import BytesParser
from pathlib import Path
from playwright.sync_api import sync_playwright

root = Path(sys.argv[1])
screens = root / "screenshots"
screens.mkdir(exist_ok=True)
# Verify the actual multipart message and CID attachment, then render its HTML.
mail = BytesParser(policy=policy.default).parsebytes((root / "email-fixture.eml").read_bytes())
assert mail.get_content_type() == "multipart/alternative"
plain = mail.get_body(preferencelist=("plain",))
html = mail.get_body(preferencelist=("html",))
assert plain and html
assert "78.5%" in plain.get_content()
related = list(mail.iter_parts())[1]
assert related.get_content_type() == "multipart/related"
logo_parts = [part for part in related.iter_parts() if part.get_content_type() == "image/png"]
assert len(logo_parts) == 1 and logo_parts[0].get_content_disposition() == "inline"
cid = logo_parts[0]["Content-ID"].strip("<>")
assert ('cid:' + cid) in html.get_content()
image = logo_parts[0].get_payload(decode=True)
assert image.startswith(b"\x89PNG\r\n\x1a\n")
(root / "email-preview.html").write_text(html.get_content().replace("cid:" + cid, "data:image/png;base64," + base64.b64encode(image).decode("ascii")), encoding="utf-8")
base = "http://127.0.0.1:8792"
names = ["dashboard", "sources", "quarterly", "employees", "sync", "profile",
         "requests", "request-detail", "restricted-pending", "restricted-email_failed", "restricted-completed", "settings", "staff", "staff-add", "connect", "links",
         "manual", "unmatched", "resolve", "verified", "login", "notice",
         "employee-no-period", "employee-portal", "submitted"]
with sync_playwright() as p:
    browser = p.chromium.launch()
    for width, height in [(1440, 1000), (390, 844), (375, 667)]:
        page = browser.new_page(viewport={"width": width, "height": height}, device_scale_factor=1)
        errors = []
        page.on("pageerror", lambda e: errors.append(str(e)))
        credit = {"status":"daily","limit":300,"used":4,"remaining":296,"checked_at":1796083200,"credit_level":"available"}
        page.route("**/index.php?page=email_usage*", lambda r: r.fulfill(json=credit))
        fixture = [{"id":"123","reference":"MR-2026-000123","period":"Q3 2026","status":"Pending","created_at":"2026-12-01 12:00:00","unread":True},{"id":"122","reference":"MR-2026-000122","period":"Q3 2026","status":"Completed","created_at":"2026-12-01 11:00:00","unread":False}]
        def notifications(route):
            if route.request.method == "POST" and "op=read_all" in (route.request.post_data or ""):
                for item in fixture:
                    item["unread"] = False
                route.fulfill(json={"status":"ok"})
            else:
                unread = [item for item in fixture if item["unread"]]
                route.fulfill(json={"status":"ok","scheduler":"active","total":len(fixture),"unread":len(unread),"items":fixture,"unread_items":unread})
        page.route("**/index.php?page=hr_notifications", notifications)
        for name in names:
            page.goto(f"{base}/{name}.html", wait_until="networkidle")
            assert page.locator("#main-content").count() == 1, name
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 1"), f"horizontal overflow: {name} {width}"
            if name == "dashboard":
                page.get_by_role("button", name="Notifications (1 unread)").click()
                assert page.locator("#hr-notification-panel").is_visible()
                assert not page.locator("#hr-scheduler-state").is_visible()
                assert page.locator(".hr-push-note").count() == 0
                assert page.get_by_text("MR-2026-000123 · Q3 2026 · Pending", exact=True).is_visible()
                assert page.locator("#hr-read-all").is_enabled()
                assert page.locator("#hr-count-all").inner_text() == "2"
                assert page.locator("#hr-count-unread").inner_text() == "1"
                assert page.locator(".hr-notification-item").count() == 2
                page.locator("#hr-filter-unread").click()
                assert page.locator(".hr-notification-item").count() == 1
                page.locator("#hr-filter-all").click()
                assert page.locator(".hr-notification-item").count() == 2
                panel = page.locator("#hr-notification-panel")
                bounds = panel.bounding_box()
                assert bounds["x"] >= 0 and bounds["x"] + bounds["width"] <= width + 1
                page.screenshot(path=str(screens / f"notifications-{width}.png"))
                page.locator("#hr-read-all").click()
                page.get_by_role("button", name="Notifications", exact=True).wait_for()
                page.locator("#hr-filter-unread").click()
                page.get_by_text("You’re all caught up", exact=True).wait_for()
                page.screenshot(path=str(screens / f"notifications-empty-{width}.png"))
                page.keyboard.press("Escape")
                assert not page.locator("#hr-notification-panel").is_visible()
                # A new request must be discovered by the active-page poll without clicking or reloading.
                fixture.insert(0, {"id":"124","reference":"MR-2026-000124","period":"Q3 2026","status":"Pending","created_at":"2026-12-01 12:01:00","unread":True})
                page.get_by_role("button", name="Notifications (1 unread)", exact=True).wait_for(timeout=7000)
                assert page.locator("#hr-notification-toast").is_visible()
            if name == "employee-portal":
                assert page.locator("#hr-notifications").count() == 0
            if name.startswith("restricted-"):
                assert page.get_by_text("Employee disclosure restricted", exact=True).is_visible()
                assert page.get_by_role("button", name="Verify & Send Email").count() == 0
                assert page.get_by_role("button", name="Retry Email").count() == 0
                assert page.get_by_role("button", name="Send Records Email Copy").count() == 0
                assert "93.21%" not in page.content()
            if name == "request-detail":
                submit = page.get_by_role("button", name="Verify & Send Email")
                assert submit.is_disabled()
                page.locator("input[name=verified]").check()
                assert submit.is_enabled()
                # Zero credits may arrive after review. Existing confirmation is
                # retained but cannot bypass the credit gate.
                credit.update(remaining=0,used=300,credit_level="exhausted")
                page.locator(".release-credit-status").wait_for(state="visible",timeout=20000)
                assert page.get_by_text("Daily email limit reached",exact=True).is_visible()
                assert submit.is_disabled()
                page.locator("input[name=verified]").uncheck()
                page.locator("input[name=verified]").check()
                assert submit.is_disabled()
                credit.update(remaining=10,used=290,credit_level="critical")
                page.get_by_role("button",name="Refresh credits",exact=True).click()
                page.get_by_text("Critical email credits",exact=True).wait_for()
                assert submit.is_enabled()
                credit.update(remaining=30,used=270,credit_level="low")
                page.get_by_role("button",name="Refresh credits",exact=True).click()
                page.get_by_text("Low email credits",exact=True).wait_for()
                assert submit.is_enabled()
                credit.update(remaining=296,used=4,credit_level="available")
                page.get_by_role("button",name="Refresh credits",exact=True).click()
                page.locator(".release-credit").wait_for(state="hidden")
                page.locator("input[name=verified]").uncheck()
                assert submit.is_disabled()
                page.locator("input[name=verified]").check()
                assert submit.is_enabled()
                if width <= 390:
                    assert page.locator(".release-confirm").evaluate("(e) => getComputedStyle(e).position === 'sticky'")
                    submit.scroll_into_view_if_needed()
                    assert submit.bounding_box()["width"] >= 200
                    page.screenshot(path=str(screens / f"request-detail-{width}.png"), full_page=True)
            if name == "quarterly":
                page.locator(".search-select-trigger").first.click()
                page.locator(".search-select-panel input:visible").fill("REPORT, FIXTURE")
                assert page.locator(".search-option:visible").count() == 1
                page.locator(".search-option:visible").first.click()
                assert page.locator("select[name=employee_id]").input_value() != ""
            if name == "manual":
                assert page.locator("select[name=item_id]").input_value() == "1000"
            if name == "unmatched":
                assert page.get_by_text("Reason for unmatched", exact=True).count() == 1
                assert page.get_by_text("Initial / full-name variation", exact=True).count() == 1
                assert page.get_by_role("link", name="Review & confirm", exact=True).count() >= 1
                assert page.get_by_text("No similar name found", exact=True).count() >= 1
            if name == "resolve":
                assert page.locator("input[name=link_mode]").input_value() == "resolve"
                assert page.locator("input[name=item_id]").input_value() == "1001"
                assert "SAMPLE, MARIA L." in page.locator("select[name=employee_id] option:checked").inner_text()
                submit = page.get_by_role("button", name="Confirm employee link")
                assert submit.is_disabled()
                page.locator("input[name=confirmed]").check()
                assert submit.is_enabled()
            if name == "links":
                assert page.locator("input[name='pair_ids[]']").count() > 0
                submit = page.get_by_role("button", name="Verify selected links")
                assert submit.is_disabled()
                page.locator("[data-link-select-all]").check()
                page.locator("input[name=confirmed]").check()
                assert submit.is_enabled()
            if name == "login":
                assert page.locator("link[href*='portal.css']").count() == 1
                assert "mode=employee" in page.get_by_role("link", name="Continue with Google").get_attribute("href")
                hr_login = page.get_by_role("link", name="HR Administration sign-in")
                remember = page.get_by_role("checkbox", name="Keep me signed in")
                assert remember.is_visible() and not remember.is_checked()
                assert "mode=staff" in hr_login.get_attribute("href")
                assert "remember_optin" not in hr_login.get_attribute("href")
                remember.check()
                assert "remember_optin=" in hr_login.get_attribute("href")
                remember.uncheck()
                assert "remember_optin" not in hr_login.get_attribute("href")
                if width <= 390:
                    assert page.locator(".portal-login-card").bounding_box()["y"] < page.locator(".portal-hero").bounding_box()["y"]
            if name == "notice":
                assert page.get_by_text("This Google account is not authorized for this portal. Contact HR.").is_visible()
                assert page.get_by_role("link", name="Return to portal").is_visible()
            if name == "employee-no-period":
                assert page.get_by_text("No reporting periods available", exact=True).is_visible()
                assert page.get_by_role("button", name="Submit records request").count() == 0
            if name == "employee-portal":
                submit = page.get_by_role("button", name="Submit records request")
                assert submit.is_disabled()
                assert page.locator("select[name=period]").input_value() == "2026:3"
                assert page.locator("input[name='records[]']").count() == 5
                assert page.locator("input[name='records[]'][value='incentives']").count() == 0
                assert page.get_by_text("Incentives Percentage", exact=True).count() == 0
                assert page.locator("#portal-record-count").inner_text() == "0 of 5 selected"
                page.locator("input[name='records[]']").first.check()
                assert page.locator("#portal-record-count").inner_text() == "1 of 5 selected"
                assert page.locator("#select-all").evaluate("(e) => e.indeterminate")
                page.locator("#select-all").check()
                assert page.locator("#portal-record-count").inner_text() == "5 of 5 selected"
                assert submit.is_disabled()
                page.locator("input[name=consent]").check()
                assert submit.is_enabled()
                page.locator("select[name=period]").select_option("")
                assert submit.is_disabled()
                page.locator("select[name=period]").select_option("2026:3")
                assert submit.is_enabled()
                page.locator("#select-all").uncheck()
                assert submit.is_disabled()
                page.locator("#select-all").check()
                assert submit.is_enabled()
                assert page.locator("details.privacy").evaluate("(e) => e.open")
                page.locator("details.privacy summary").click()
                assert not page.locator("details.privacy").evaluate("(e) => e.open")
                page.locator("details.privacy summary").click()
            if name == "submitted":
                assert page.get_by_text("MR-2026-000123", exact=True).is_visible()
                assert page.get_by_role("link", name="Submit another request").is_visible()
            if name == "dashboard":
                assert page.locator("link[href*='portal.css']").count() == 0
            if name == "dashboard" and width <= 390:
                page.locator(".nav-toggle").click()
                page.locator("#hr-nav").wait_for(state="visible")
                assert page.locator("body").evaluate("(e) => e.classList.contains('mobile-drawer-open')")
                assert page.locator(".mobile-nav-close").evaluate("(e) => e === document.activeElement")
                assert page.locator(".app-workspace").evaluate("(e) => e.inert")
                page.locator(".mobile-nav-close").click()
                page.locator("#hr-nav").wait_for(state="hidden")
                assert not page.locator(".app-workspace").evaluate("(e) => e.inert")
                page.locator(".nav-toggle").click()
                page.locator("#hr-nav").wait_for(state="visible")
                page.keyboard.press("Escape")
                page.locator("#hr-nav").wait_for(state="hidden")
                assert page.locator(".nav-toggle").evaluate("(e) => e === document.activeElement")
            if name in ["dashboard", "requests"] and width <= 390:
                cards = page.locator(".request-card-table tbody tr")
                assert cards.count() > 0
                assert cards.first.evaluate("(e) => getComputedStyle(e).display === 'grid'")
                assert page.locator(".request-card-table").evaluate("(e) => e.scrollWidth <= e.clientWidth + 1")
                assert cards.first.get_by_role("link", name="Open", exact=True).is_visible()
            if name == "requests" and width <= 390:
                page.locator(".request-filter-panel summary").click()
                assert page.locator(".request-filter-panel").evaluate("(e) => e.open")
                page.locator("#request-select-all").check()
                assert page.locator("#delete-selected-requests").is_enabled()
                page.locator("#request-select-all").uncheck()
                assert page.locator("#delete-selected-requests").is_disabled()
            if name in ["dashboard", "requests", "employees", "request-detail", "sources", "quarterly", "manual", "unmatched", "resolve", "employee-portal", "login", "notice", "employee-no-period", "submitted"]:
                page.screenshot(path=str(screens / f"{name}-{width}.png"), full_page=True)
        page.goto(f"{base}/email-preview.html", wait_until="networkidle")
        assert page.get_by_text("HR VERIFIED", exact=False).is_visible()
        assert page.get_by_text("78.5%", exact=True).is_visible()
        assert page.locator('img[alt="RS8"]').evaluate("(e) => e.complete && e.naturalWidth === 208 && e.naturalHeight === 63")
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth + 1"), "Email overflows on mobile"
        page.screenshot(path=str(screens / f"email-preview-{width}.png"), full_page=True)
        assert not errors, errors
        page.close()
    # Isolated device fixtures; no real browser subscriptions or provider calls.
    for permission, registered, scheduler in [("granted", True, "active"), ("default", False, "active"), ("denied", False, "error")]:
        page = browser.new_page(viewport={"width": 375, "height": 667})
        errors = []
        page.on("pageerror", lambda e: errors.append(str(e)))
        page.add_init_script(f"""Object.defineProperty(Notification, 'permission', {{get: () => '{permission}', configurable:true}});
        navigator.serviceWorker.getRegistration = async () => ({{pushManager: {{getSubscription: async () => {str(registered).lower()} ? {{endpoint:'https://example.test/push/fixture',unsubscribe:async()=>true}} : null}}}});
        """)
        def device_fixture(route):
            body = route.request.post_data or ""
            if "op=device" in body:
                route.fulfill(json={"status":"ok","enabled":registered})
            elif "op=disable" in body:
                route.fulfill(json={"status":"ok"})
            else:
                route.fulfill(json={"status":"ok","scheduler":scheduler,"total":0,"unread":0,"items":[],"unread_items":[]})
        page.route("**/index.php?page=hr_notifications", device_fixture)
        page.route("**/index.php?page=email_usage", lambda r: r.fulfill(json={"status":"daily","limit":300,"used":4,"remaining":296,"checked_at":1796083200}))
        page.goto(f"{base}/dashboard.html", wait_until="networkidle")
        page.get_by_role("button", name="Notifications", exact=True).click()
        toggle = page.locator("#hr-push-toggle")
        assert page.locator(".hr-push-note").count() == 0
        if registered:
            page.get_by_role("button", name="Disable", exact=True).wait_for()
            assert toggle.get_attribute("aria-pressed") == "true"
            assert not page.locator("#hr-device-status").is_visible()
            assert not page.locator("#hr-scheduler-state").is_visible()
            toggle.click()
            page.get_by_role("button", name="Enable", exact=True).wait_for()
            assert toggle.get_attribute("aria-pressed") == "false"
            assert not page.locator("#hr-device-status").is_visible()
        elif permission == "denied":
            assert toggle.is_disabled()
            assert page.get_by_text("Blocked in browser settings", exact=True).is_visible()
            assert page.locator("#hr-scheduler-state").is_visible()
        else:
            assert toggle.is_enabled()
            assert not page.locator("#hr-device-status").is_visible()
            assert not page.locator("#hr-scheduler-state").is_visible()
        assert not errors, errors
        page.close()
    page = browser.new_page(viewport={"width": 375, "height": 667})
    alerts = [{"id":"credit:1","kind":"credit_low","remaining":30,"created_at":"2026-12-02 09:00:00","unread":True},
              {"id":"credit:2","kind":"credit_exhausted","remaining":0,"created_at":"2026-12-02 09:01:00","unread":True},
              {"id":"credit:3","kind":"credit_restored","remaining":300,"created_at":"2026-12-02 09:02:00","unread":True}]
    def credit_notifications(route):
        if route.request.method == "POST" and "op=read_all" in (route.request.post_data or ""):
            for item in alerts:
                item["unread"] = False
            route.fulfill(json={"status":"ok"})
        else:
            unread = [item for item in alerts if item["unread"]]
            route.fulfill(json={"status":"ok","scheduler":"active","total":len(alerts),"unread":len(unread),"items":alerts,"unread_items":unread})
    page.route("**/index.php?page=hr_notifications", credit_notifications)
    page.route("**/index.php?page=email_usage*", lambda r: r.fulfill(json={"status":"daily","limit":300,"used":0,"remaining":300,"credit_level":"available","checked_at":1796083200}))
    page.goto(f"{base}/dashboard.html", wait_until="networkidle")
    page.get_by_role("button",name="Notifications (3 unread)",exact=True).click()
    for title in ["Low email credits","Daily email limit reached","Email credits restored"]:
        assert page.get_by_text(title,exact=True).is_visible()
    assert page.locator(".credit-alert").count() == 3
    page.screenshot(path=str(screens / "credit-alerts-375.png"))
    page.locator("#hr-read-all").click()
    page.get_by_role("button",name="Notifications",exact=True).wait_for()
    page.locator("#hr-filter-unread").click()
    assert page.locator(".credit-alert").count() == 0
    page.close()
    browser.close()
print("Desktop/mobile layout, native selection, navigation, confirmation and email-credit controls passed.")
