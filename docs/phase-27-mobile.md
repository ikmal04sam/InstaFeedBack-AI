# Phase 27 | Mobile interface checks

Chrome displayed the compiled production assets in local frames using an authenticated synthetic Laravel test user. No student records or UAT responses were submitted. The four screens were Dashboard, New essay, Essay review and Student acceptance questionnaire.

| Viewport width | Horizontal overflow on the four screens | Visible text fields smaller than 16 px |
|---|---|---|
| 320 px, light | 0 px | 0 |
| 320 px, dark | 0 px | 0 |
| 390 px, light | 0 px | 0 |
| 768 px, light | 0 px | 0 |

The preview checks document width and the computed font size of rendered inputs, text areas and selects. Checkboxes are excluded. Chrome checks covered opening and closing the navigation drawer, focusing the writing field, jumping to feedback, and opening UAT ratings and review. Phone browser keyboards, screen readers and live submission over mobile data still require device testing.

## Repeat on the hosting PC

After a production frontend build, run the following in PowerShell from the project root.

~~~powershell
$env:MOBILE_PREVIEW='1'
php artisan test --filter=MobileLayoutsTest
Remove-Item Env:MOBILE_PREVIEW
python -B tests/Mobile/preview.py
~~~

Open http://127.0.0.1:8964/ in Chrome. Select a width and wait for the four page measurements. Use the local preview for layout checks only. It serves static fixtures and has no form submission or login handler. Press Ctrl+C in the preview terminal to stop it. Regenerate the fixtures after changing the production build.
