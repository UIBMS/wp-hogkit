# HK-01.3 — Dashboard design system

Status: product-owner direction approved; detailed design/prototype pending review.
Date: 2026-12-16

## Approved decisions

- Hybrid navigation: one HogKit WordPress menu entry, persistent application header with Overview, Products, Settings and Diagnostics; product-specific subnavigation within its workspace.
- Warm amber visual identity, distinct from PostHog and compatible with the WordPress host.
- Compact, professional density and a grouped list Product Center.
- Access enabled modules through a product selector and the Product Center.
- Modular dashboard widgets, individually visible and reorderable. Future preference persistence is per WordPress user and site.
- Light, dark and automatic appearance; automatic follows system preference.

## Inspiration and independence

PostHog's [Quill architecture](https://github.com/PostHog/posthog/blob/master/packages/quill/AGENTS.md), [frontend conventions](https://posthog.com/handbook/engineering/conventions/frontend-coding), [visual identity](https://posthog.com/handbook/brand/visual-identity) and [navigation priorities](https://posthog.com/handbook/product/product-priorities) motivate the layered design-token/component approach, restrained flat surfaces, consistent navigation, accessibility and separate loading/error/empty states.

HogKit has its own palette, layout, wordmark and components. We do not import PostHog's branding, illustrations or proprietary interface, or assume its frontend stack. The placeholder HK monogram is not the final logo.

## Design tokens (prototype baseline)

| Token | Light | Dark | Purpose |
|---|---|---|---|
| Canvas | #F5F4F0 | #181816 | App background |
| Surface | #FFFFFF | #232421 | Cards and form areas |
| Surface alternate | #F9F8F5 | #2A2B27 | Table headers and secondary regions |
| Text | #262626 | #F0EEE8 | Primary text |
| Muted text | #62635D | #B9B8AE | Secondary text |
| Border | #E4E1DA | #41423B | Boundaries |
| Accent | #C18432 | #E4AC65 | Chart and selection accents |
| Accent text | #885514 | #E4AC65 | High-contrast action/selection text |
| Accent tint | #FAEEDB | #382C1D | Selection background |
| Primary button | #885514 | #E4AC65 | High-contrast actions |
| Primary button text | #FFFFFF | #20180F | Primary button foreground |
| Success | #217449 | #85D5A5 | Healthy/positive status |
| Warning | #885514 | #F4CB85 | Pending or stale |
| Danger | #A92D30 | #FF9B96 | Error/destructive status |
| Focus | #885514 | #E4AC65 | Visible keyboard focus |

System font; 14px default; compact scale (12, 13, 14, 16, 20, 26px); tabular numbers. 4px spacing scale (4, 8, 12, 16, 24, 32). 6px standard radius; 10px larger panels; no decorative gradients or motion. Use borders, grouping and whitespace rather than shadows. Ensure readable text contrast and 44px touch targets on narrow layouts where feasible. Test contrast, zoom, accessibility and WordPress integration before release.

## Layout and interactions

- Keep application navigation stable; selector lists only accessible enabled products. An empty selector indicates no enabled product.
- Overview shows only enabled module widgets. No collection means no fabricated reports; disconnected view shows setup guidance. Report time range and freshness are visible; metric values are distinguished from loading, error, empty and stale states.
- Widgets can be selected and reordered using an accessible dialog, keyboard controls and reset. Actual changes persist per user/site in production, not globally.
- Product Center lists grouped products using a compact list, filter and search. Status represents implementation and enablement; real product eligibility/access and errors add distinct states. Only implemented, available products expose activation controls. Planned products are informational.
- Each product owns workspace screen content, uses core report toolbar, metric cards and table components; Web Analytics proposes Overview, Pages, Sources, Audience and Configuration. Use actual metrics, scope/timezone and definitions when live.
- Global Settings: Connection, Privacy, Collection, Appearance, Advanced. Product-specific settings belong to its workspace. Never display a secret; production credential controls stay server-side.
- Diagnostics: connection, collection, report service, privacy, and known issues; use action-oriented errors and sanitized logs where appropriate.
- Desktop retains the WordPress sidebar and full-width HogKit app. At narrow widths collapse host context, wrap primary header and adapt metric grids; tables scroll in their containers. Product selector and theme controls remain available.
- Use semantic elements, keyboard-native controls, labels, accessible dialog focus, non-color status labels, visible focus rings and reduced-motion support. Responsive/keyboard checks precede approval.

## Implementation boundary

The design system is the reusable visual contract for future modules. Shared UI components should be built once and use scoped HogKit design tokens; do not override global WordPress styles. Choose actual WordPress/JS dependencies and persistence in HK-01.5–01.6.

The standalone [interactive prototype](../prototypes/hogkit-dashboard.html) uses synthetic fixture data and an illustrative host shell, no remote requests, no credentials and no operational SDK. It demonstrates design behavior, not WordPress installation or PostHog compatibility.

## Prototype verification

- JavaScript syntax, static HTML duplicate IDs and embedded assets checked; no external asset references.
- `node prototypes/verify-logic.cjs` passes with a lightweight mocked DOM: theme resolution, date ranges, filters, workspace views, disabled/disconnected states, widget visibility, persistence and diagnostics.
- Browser verification script: `node prototypes/verify-dashboard.cjs` (requires locally installed Playwright and its Chromium browser; alternatively specify a compatible executable using `CHROMIUM_PATH`). It covers navigation, theme changes, widget controls, product controls, responsive overflow and console/network errors.
- Browser run blocked in this environment because Chromium's executable is missing. Real browser interaction, visual rendering, responsive behavior and accessibility verification remain pending. Prototype is for design review rather than production.

To review, download the HTML file and open it directly in a modern browser. All demo preferences are stored locally in the browser. Reset them by clearing this file's browser storage.
