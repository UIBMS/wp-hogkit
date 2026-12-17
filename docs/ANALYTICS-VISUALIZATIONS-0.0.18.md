# Analytics visualizations — v0.0.18

This batch turns the optional detailed Web Analytics data into charts that can be inspected in the HogKit admin dashboard. All charts use the saved, bounded PostHog aggregate Endpoint. They do not fetch raw events or call third-party chart services.

## Included views

- Daily line chart with selectable pageviews, unique visitors or sessions and keyboard-accessible date points.
- Traffic-channel donut with a selectable legend and session counts.
- Entry-to-exit session-flow diagram, ranked by sessions for the selected period. It shows the start and end page of a session; intermediate page steps are not present in the current aggregate data contract.
- Horizontal bar charts for content, acquisition, geography and device/browser breakdowns.
- Country choropleth with visitors, pageviews or sessions selector, click/keyboard selection and top-country ranking.
- Weekday/hour activity heatmap in the PostHog project time zone.
- Core Web Vitals p75 and sample-count bars with Good / Needs improvement / Poor thresholds.

## Map data

The map uses a compact country-boundary JSON asset bundled under `assets/admin/`. The source topology and generator are retained in the repository under `assets/admin/world-countries-110m.topojson` and `scripts/build_world_map.py`. No tiles, geocoding, or browser request to an external map host are used. Map values come from HogKit's existing country aggregate; countries without matching GeoIP data are shown with no value.

## Validation notes

The endpoint query was checked against the connected PostHog project and accepts the expanded result shape. The admin asset URL is validated as same-origin before it is fetched. The v0.0.18 demo deployment is for manual verification of the charts against the site's current PostHog data.
