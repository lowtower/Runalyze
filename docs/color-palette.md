# Color palette

The interface has a light and a dark theme, the daisyUI themes `runalyze` and `runalyze-dark` in [`assets/styles/app.css`](../assets/styles/app.css). That file is the only source of the colors. This page and the image describe it, and `tests/Component/Design/ColorPaletteTest.php` fails when a value differs.

![Color palette of the light and the dark theme](images/color-palette.svg)

## Colors

The contrast applies to the text on the color, or for text, borders and chart colors to the color on a card, and for `neutral-emphasis` to the color on `neutral`.

| Role | Theme name | Light | Contrast | Dark | Contrast |
| --- | --- | --- | ---: | --- | ---: |
| **Surfaces and lines** | | | | | |
| Page background | `base-200` | `#F3F6FD` | 16.5 : 1 | `#080F2A` | 17.0 : 1 |
| Cards and tables | `base-100` | `#FFFFFF` | 17.8 : 1 | `#0F1A42` | 15.2 : 1 |
| Every second row of a table | `zebra` | `#F3F6FD` | 16.5 : 1 | `#080F2A` | 17.0 : 1 |
| Decorative lines | `base-300` | `#D3DCEF` | | `#26366F` | |
| Borders of controls | `outline` | `#6F7DA3` | 4.1 : 1 | `#6F7DA3` | 4.1 : 1 |
| **Actions** | | | | | |
| Selection, links, buttons | `primary` | `#10277F` | 13.0 : 1 | `#99B8FD` | 9.5 : 1 |
| Text on it | `primary-content` | `#FFFFFF` | | `#06102F` | |
| Coral: upload, current month, new items | `secondary` | `#FF7A59` | 7.3 : 1 | `#FF8A6C` | 8.1 : 1 |
| Text on it | `secondary-content` | `#06102F` | | `#06102F` | |
| Aqua: second accent, only an option of progress bars | `accent` | `#06717A` | 5.8 : 1 | `#3BCDDC` | 9.8 : 1 |
| Text on it | `accent-content` | `#FFFFFF` | | `#06102F` | |
| Navigation, summaries | `neutral` | `#10277F` | 8.7 : 1 | `#0B1538` | 12.0 : 1 |
| Text on it | `neutral-content` | `#C2D4FD` | | `#C2D4FD` | |
| Emphasized text, links and focus on it | `neutral-emphasis` | `#FFFFFF` | 13.0 : 1 | `#FFFFFF` | 17.8 : 1 |
| Current page in the navigation | `nav-active` | `#FFFFFF` | 13.0 : 1 | `#99B8FD` | 9.5 : 1 |
| Text on it | `nav-active-content` | `#10277F` | | `#06102F` | |
| **Text** | | | | | |
| Text | `base-content` | `#0B1538` | 17.8 : 1 | `#EEF3FF` | 15.2 : 1 |
| Muted text | `muted` | `#4C5877` | 7.1 : 1 | `#AEBBDF` | 8.8 : 1 |
| **Status** | | | | | |
| Success | `success` | `#057743` | 5.6 : 1 | `#41D686` | 10.0 : 1 |
| Text on it | `success-content` | `#FFFFFF` | | `#06102F` | |
| Warning | `warning` | `#865900` | 6.1 : 1 | `#FFBD59` | 11.3 : 1 |
| Text on it | `warning-content` | `#FFFFFF` | | `#06102F` | |
| Error | `error` | `#B3123A` | 6.9 : 1 | `#FF8F9E` | 8.6 : 1 |
| Text on it | `error-content` | `#FFFFFF` | | `#06102F` | |
| Information | `info` | `#2247D1` | 7.3 : 1 | `#6E96FB` | 6.6 : 1 |
| Text on it | `info-content` | `#FFFFFF` | | `#06102F` | |
| **Charts and zones** | | | | | |
| First series | `chart-1` | `#2247D1` | 7.3 : 1 | `#5B82F5` | 4.8 : 1 |
| Second series | `chart-2` | `#E0552F` | 3.8 : 1 | `#E8663F` | 5.1 : 1 |
| Third series | `chart-3` | `#0695A6` | 3.6 : 1 | `#17B0BE` | 6.4 : 1 |
| Fourth series | `chart-4` | `#8A1F66` | 8.5 : 1 | `#B9549B` | 3.9 : 1 |
| Zone 1 | `zone-1` | `#C2D4FD` | | `#1F3FB8` | |
| Zone 2 | `zone-2` | `#99B8FD` | | `#3E6AEE` | |
| Zone 3 | `zone-3` | `#6E96FB` | | `#6E96FB` | |
| Zone 4 | `zone-4` | `#2247D1` | | `#99B8FD` | |
| Zone 5 | `zone-5` | `#10277F` | | `#E0EAFE` | |

## Shades of blue

Most blues come from one scale. The gaps in the numbers are shades of the first draft that no theme uses. The remaining blues, such as surfaces, lines and text, are only in the table above.

| Shade | Value | Light theme | Dark theme |
| ---: | --- | --- | --- |
| 100 | `#E0EAFE` | | `zone-5` |
| 200 | `#C2D4FD` | `neutral-content`, `zone-1` | `neutral-content` |
| 300 | `#99B8FD` | `zone-2` | `primary`, `nav-active`, `zone-4` |
| 400 | `#6E96FB` | `zone-3` | `info`, `zone-3` |
| 500 | `#3E6AEE` | | `zone-2` |
| 600 | `#2247D1` | `info`, `chart-1`, `zone-4` | |
| 800 | `#10277F` | `primary`, `neutral`, `nav-active-content`, `zone-5` | |
| 950 | `#06102F` | `secondary-content` | `primary-content`, `secondary-content`, `accent-content`, `nav-active-content`, `info-content`, `success-content`, `warning-content`, `error-content` |

## Rules

- Use the names of the theme, never fixed values: `bg-primary`, `text-muted` or `border-outline` in templates, `var(--color-primary)` in stylesheets and `ChartColor` in PHP.
- Put text on a colored area only in the matching `-content` color. Both themes then keep the contrast.
- Text needs a contrast of at least 4.5 : 1. Borders of controls and chart series need 3 : 1.
- Use as few colors as possible. Coral (`secondary`) marks only what should stand out at once, such as the upload or the current month. Its contrast on light cards is only 2.6 : 1, so use it for areas with `secondary-content` on them, never for text or thin lines on a card. Where it stands for a value, such as in the monthly bars, show the number too.
- Status colors stand only for a status. Add an icon, a sign or a text, because not everybody can tell the colors apart.
- Separate areas with `base-200` and `base-300`. `outline` is for borders of controls, which have to be visible, and for lines that step back in sketches and charts.
- Mark what is selected or hovered in a chart in blue, not in coral or orange.
- Use `chart-1` to `chart-4` for series in this order where no meaning is given, and `zone-1` to `zone-5` for levels of intensity from low to high. The zones have no contrast of their own, so label them.
- The chart colors differ for people with red-green color blindness, too. Check this when one of them changes.
- Transparent icons keep a contrast of at least 3 : 1. An opacity of 75 % is enough to make them step back.

## Changing a color

1. Change the value in both themes in `assets/styles/app.css`.
2. Change it in the tables above, including the contrast, and in [`images/color-palette.svg`](images/color-palette.svg).
3. Run `vendor/bin/phpunit tests/Component/Design/ColorPaletteTest.php`. It names every value that differs and every contrast that is too low.
4. Run `npm run build` and check the page `/_ui` in both themes, see [Frontend build](frontend-build.md).
