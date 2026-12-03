# Chatbot orientation and touch fix

Base: 9aac162d213d70b17239ebe8f3042fccbd05d019. Branch: fix/chatbot-orientation-touch. No merge/deployment authorized.

## Confirmed source findings
Both assistants retained a hit-testable fixed panel during Framer Motion exit and scheduled an uncancelled input focus 250 ms after opening. They used fixed height/vh and page-level scrollIntoView. The shell drawer retained an interactive full-screen exit layer in a separate stacking context. These are concrete code defects, not proof of the reported physical-device freeze.

## Implementation
Immediate removal of closed panels and suggestions, bounded visual viewport geometry, CSS restriction guard aligned with existing warning/admin breakpoints, local scroll, explicit user focus only, copy timer cleanup, and reduced-motion support. Chat state and pending API requests remain in the existing assistant component. No backend, authentication, session or database edits. Drawer closes on disallowed orientation/desktop transitions and is immediately removed; chatbot is hidden while drawer is present.

## Validation
GitHub Actions includes locked frontend build, scoped lint, existing security suites, built-app Chromium and WebKit touch matrix at 13 sizes and test-only AppShell integration. Keyboard metrics are simulated, not a native OS keyboard; physical device validation remains pending. CI results must be checked against the final head. No production fixtures or requests.

## Browser input coverage correction
Previous CI run 47183604958 passed 57/58 cases (all 52 viewport cases and four keyboard/request cases). The sole failure was Playwright's unsupported mouse.wheel in mobile WebKit. The mobile WebKit case still uses real touch taps and hit-testing before and after a real DOM scroll; native swipe is not available through the runner. A separate desktop WebKit context at 390x844 tests native wheel scrolling and subsequent touch taps. Chromium continues to use native CDP touch swipes. No scenarios removed, and a 59th case is added. Physical iOS swipe and real system keyboard behavior require device testing.
