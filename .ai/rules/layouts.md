---
paths:
  - resources/js/layouts/AppLayout.vue
---

# Layouts

## The phone tab bar must be able to shrink: never min-w-max on a tab
Each tab is `min-w-0 flex-auto` (as wide as its label asks, sharing the rest), the pill `max-w-full`, the label `max-w-full truncate`. With `min-w-max` the five tabs could not get narrower than their labels, so with the phone's text size enlarged (an Android WebView's textZoom follows the system font size) the bar ran past the screen and the profile tab was cut off: 17px at 360px wide with 130% text in Norwegian ("Arrangementer"), reported by the owner from someone's phone 2026-11-22. A new tab or a longer label must keep all tabs on screen at 320px with text at 200%; to check, multiply the --text-* tokens in the browser (rem-based spacing must not grow with them).
