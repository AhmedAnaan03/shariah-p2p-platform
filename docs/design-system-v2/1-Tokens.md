# Token reference

Every value for all four combinations. `CL` Conventional·Light, `SL` Shariah·Light, `CD` Conventional·Dark, `SD` Shariah·Dark. In code a token is the CSS variable of the same name (`--surface`), or the Tailwind utility listed in Implementation (`bg-surface`). `{name}` is an alias.

## Colour

| Token | CL | SL | CD | SD | Use |
|---|---|---|---|---|---|
| `canvas` | `#F0F2F5` | `#EEF3EF` | `#0B0D11` | `#080F0D` | Page background (the canvas), bottom stop of the canvas gradient. Tiles float on it; never put body text straight on it except page titles and the header. |
| `canvas-top` | `#E6E9EE` | `#E1ECE5` | `#131823` | `#0D1E1A` | Top stop of the canvas gradient: linear-gradient(180deg, canvas-top, canvas 480px). In Shariah mode this is where the pale sage shows. |
| `surface` | `#FFFFFF` | `#FFFFFF` | `#161A21` | `#111B19` | Cards, tiles, nav rail, table panels. No border; separation comes from shadow-card. |
| `surface-raised` | `#FFFFFF` | `#FFFFFF` | `#1E232C` | `#182523` | Floating layers above a tile: tooltips, menus, popovers, modals, toasts. |
| `surface-sunken` | `#F4F5F8` | `#F2F6F3` | `#1C2129` | `#16221F` | Inset areas inside a tile: table header pill, input and select fills, segmented-control track, icon-button grounds. |
| `surface-hover` | `#F7F8FA` | `#F5F8F6` | `#1A1F27` | `#14201D` | Hovered table rows and list items on surface. |
| `line` | `#E6E8EC` | `#E1E8E3` | `#262C36` | `#22322E` | Decorative hairlines only (dividers inside a card, chart grid). Never the only boundary of a control. |
| `control-border` | `#838B99` | `#7C8C83` | `#667082` | `#617670` | 1px border of inputs, selects, checkboxes and the outline button. Holds 3:1 on surface and surface-sunken. |
| `ink` | `#0F1218` | `#0B1B18` | `#F2F4F7` | `#EEF5F1` | Primary text and figures on canvas, canvas-top, surface, surface-raised, surface-sunken and surface-hover. |
| `ink-muted` | `#596070` | `#53625B` | `#A3ABB8` | `#9EB1A9` | Secondary text: subtitles, table headers, merchant sub-lines, axis labels. Legible on canvas, canvas-top and every surface. |
| `ink-subtle` | `#687080` | `#61716A` | `#8C95A3` | `#879A92` | Placeholders and tertiary meta on surface and surface-sunken only. Not on canvas. |
| `accent` | `#D9E6FF` | `#D5ECDF` | `#233658` | `#1B3D33` | The one soft accent fill: active nav pill, primary button, selected tab indicator, highlighted row. Always carries on-accent text. |
| `accent-hover` | `#C8DAFF` | `#C3E3D1` | `#2B416A` | `#224A3E` | Hover and pressed fill of accent surfaces. |
| `on-accent` | `#0B2A5E` | `#092328` | `#DCE7FF` | `#D3EFDF` | Text and icons on accent and accent-hover. |
| `accent-strong` | `#2E62D9` | `#2A835F` | `#7FA6F5` | `#8BBB92` | Accent marks that must hold 3:1 on surface: progress fills, FundingRing arc, checkbox ticks, the active chart bar outline, focus ring. |
| `accent-ink` | `#2453C4` | `#12544F` | `#9DBBF7` | `#A5D3AE` | Accent-coloured text: links, 'See all', inline actions. Legible on surface and surface-sunken. |
| `focus-ring` | `{accent-strong}` | `{accent-strong}` | `{accent-strong}` | `{accent-strong}` | Keyboard focus: 2px ring with a 2px gap in the ground colour. Alias of accent-strong, 3:1 on every surface. |
| `success-soft` | `#DEF3E6` | `#DDF1E3` | `#12301F` | `#11301F` | Ground of Completed and Funded pills. |
| `success-ink` | `#0F5F3A` | `#0F5F3A` | `#86DCA9` | `#86DCA9` | Text and icon on success-soft. |
| `success` | `#1E8A55` | `#1E8A55` | `#4CC285` | `#4CC285` | Success marks (icons, dots, chart status) on surface. Never a series colour. |
| `warning-soft` | `#FCF0D3` | `#FBEFD2` | `#33270D` | `#33270D` | Ground of Pending and Due soon pills, warning banners. |
| `warning-ink` | `#774A00` | `#774A00` | `#F2C468` | `#F2C468` | Text and icon on warning-soft. |
| `warning` | `#B07800` | `#B07800` | `#E0A630` | `#E0A630` | Warning marks on surface. |
| `danger-soft` | `#FCE4E2` | `#FCE4E2` | `#3A1817` | `#3A1817` | Ground of Failed and Overdue pills, error banners, destructive confirmations. |
| `danger-ink` | `#A11F1F` | `#A11F1F` | `#FFA39B` | `#FFA39B` | Text and icon on danger-soft; error text under inputs on surface. |
| `danger` | `#D03A32` | `#D03A32` | `#F06A60` | `#F06A60` | Danger marks on surface: invalid input border, destructive button fill (with on-danger). |
| `on-danger` | `#FFFFFF` | `#FFFFFF` | `#2A0B09` | `#2A0B09` | Text on a solid danger fill (destructive confirm button). |
| `info-soft` | `#E2EAFB` | `#DCEFEC` | `#172848` | `#10302C` | Ground of Under review pills and info banners. |
| `info-ink` | `#2347A6` | `#12544F` | `#A2BFF8` | `#8FD6CA` | Text and icon on info-soft. |
| `info` | `#3A68D8` | `#1F7F73` | `#6E97F0` | `#4FB7A8` | Info marks on surface. |
| `neutral-soft` | `#EDEFF3` | `#ECF0ED` | `#232A34` | `#1F2B28` | Ground of neutral pills (Draft, Closed) and count chips. |
| `neutral-ink` | `#474F5C` | `#45524C` | `#B6BECA` | `#B1C2BB` | Text and icon on neutral-soft. |
| `risk-a` | `#0F7B6C` | `#0F7B6C` | `#3CC0AB` | `#3CC0AB` | Risk grade A mark: meter segments and chart marks. Always beside the letter A; 3:1 on surface. |
| `risk-b` | `#4C9A3A` | `#4C9A3A` | `#86C76A` | `#86C76A` | Risk grade B mark: meter segments and chart marks. Always beside the letter B; 3:1 on surface. |
| `risk-c` | `#B08400` | `#B08400` | `#E2B93B` | `#E2B93B` | Risk grade C mark: meter segments and chart marks. Always beside the letter C; 3:1 on surface. |
| `risk-d` | `#D2652A` | `#D2652A` | `#F59A5C` | `#F59A5C` | Risk grade D mark: meter segments and chart marks. Always beside the letter D; 3:1 on surface. |
| `risk-e` | `#C2362F` | `#C2362F` | `#F27A70` | `#F27A70` | Risk grade E mark: meter segments and chart marks. Always beside the letter E; 3:1 on surface. |
| `risk-a-soft` | `#DBF0EC` | `#DBF0EC` | `#10302B` | `#10302B` | Ground of the grade A chip; the letter sits on it in ink. |
| `risk-b-soft` | `#E3F1DD` | `#E3F1DD` | `#1D2F15` | `#1D2F15` | Ground of the grade B chip; the letter sits on it in ink. |
| `risk-c-soft` | `#F7EFD2` | `#F7EFD2` | `#322A0E` | `#322A0E` | Ground of the grade C chip; the letter sits on it in ink. |
| `risk-d-soft` | `#FBE7DA` | `#FBE7DA` | `#3A2214` | `#3A2214` | Ground of the grade D chip; the letter sits on it in ink. |
| `risk-e-soft` | `#FBE2E0` | `#FBE2E0` | `#3A1816` | `#3A1816` | Ground of the grade E chip; the letter sits on it in ink. |
| `chart-1` | `#2E62D9` | `#2A835F` | `#5A8BEA` | `#3FA374` | Series 1 (follows the mode accent hue). Categorical order is fixed: chart-1 … chart-5; never cycled. |
| `chart-2` | `#E0702E` | `#E0702E` | `#E0702E` | `#E0702E` | Series 2 (orange). Not a status colour: warning is amber, danger is red. |
| `chart-3` | `#0F9C86` | `#3B6FD0` | `#14A88F` | `#5A8BEA` | Series 3 (aqua in Conventional, blue in Shariah). |
| `chart-4` | `#7A3E9D` | `#7A3E9D` | `#9550B8` | `#9550B8` | Series 4 (plum). Validated all-pairs against 1–3 for CVD in all four themes. |
| `chart-5` | `#8A92A0` | `#85908A` | `#6E7787` | `#6E7F78` | Series 5 / 'Other'. A sixth category folds into Other. |
| `chart-bar` | `#7090DB` | `#5E9A79` | `#5B7FCC` | `#5D9A79` | Single-series bars (default state). 3:1 on surface. |
| `chart-bar-active` | `#1F4FC2` | `#1A6A4B` | `#B3CBFA` | `#B8DFBD` | The highlighted or hovered bar. |
| `chart-track` | `#EEF2FB` | `#EBF3EE` | `#1D2433` | `#17261F` | Full-height rounded track behind each bar; decorative. |
| `chart-ref` | `{ink-muted}` | `{ink-muted}` | `{ink-muted}` | `{ink-muted}` | Dashed reference lines (average, target). Alias of ink-muted. |
| `scrim` | `rgba(15, 18, 24, 0.28)` | `rgba(9, 35, 40, 0.26)` | `rgba(0, 0, 0, 0.55)` | `rgba(0, 0, 0, 0.55)` | Backdrop behind modals and sheets, paired with blur-backdrop. |
| `skeleton` | `#ECEEF2` | `#E8EFEA` | `#1F242D` | `#1A2724` | Skeleton block base on surface. |
| `skeleton-shine` | `#F7F8FA` | `#F5F9F6` | `#2A303A` | `#23332F` | Moving highlight of the skeleton shimmer. |

## Contrast (WCAG 2.x)

Checked by script for every pair a usage note promises. Text needs 4.5:1, marks, control borders and the focus ring 3:1.

| Foreground | Background | Needs | CL | SL | CD | SD |
|---|---|---|---|---|---|---|
| `ink` | `canvas` | 4.5:1 | 16.72 | 15.79 | 17.65 | 17.49 |
| `ink` | `canvas-top` | 4.5:1 | 15.41 | 14.64 | 16.12 | 15.58 |
| `ink` | `surface` | 4.5:1 | 18.75 | 17.73 | 15.83 | 15.88 |
| `ink` | `surface-raised` | 4.5:1 | 18.75 | 17.73 | 14.31 | 14.28 |
| `ink` | `surface-sunken` | 4.5:1 | 17.20 | 16.26 | 14.67 | 14.79 |
| `ink` | `surface-hover` | 4.5:1 | 17.64 | 16.59 | 15.02 | 15.12 |
| `ink-muted` | `canvas` | 4.5:1 | 5.62 | 5.73 | 8.40 | 8.59 |
| `ink-muted` | `canvas-top` | 4.5:1 | 5.18 | 5.31 | 7.67 | 7.65 |
| `ink-muted` | `surface` | 4.5:1 | 6.30 | 6.43 | 7.54 | 7.80 |
| `ink-muted` | `surface-raised` | 4.5:1 | 6.30 | 6.43 | 6.81 | 7.02 |
| `ink-muted` | `surface-sunken` | 4.5:1 | 5.78 | 5.89 | 6.99 | 7.26 |
| `ink-muted` | `surface-hover` | 4.5:1 | 5.93 | 6.01 | 7.15 | 7.43 |
| `ink-subtle` | `surface` | 4.5:1 | 4.98 | 5.15 | 5.77 | 5.92 |
| `accent-ink` | `surface` | 4.5:1 | 6.75 | 8.73 | 9.04 | 10.49 |
| `control-border` | `surface` | 3:1 | 3.43 | 3.54 | 3.49 | 3.63 |
| `danger-ink` | `surface` | 4.5:1 | 7.69 | 7.69 | 9.11 | 9.18 |
| `ink-subtle` | `surface-sunken` | 4.5:1 | 4.57 | 4.72 | 5.35 | 5.51 |
| `accent-ink` | `surface-sunken` | 4.5:1 | 6.20 | 8.00 | 8.38 | 9.77 |
| `control-border` | `surface-sunken` | 3:1 | 3.15 | 3.24 | 3.24 | 3.38 |
| `danger-ink` | `surface` | 4.5:1 | 7.69 | 7.69 | 9.11 | 9.18 |
| `on-accent` | `accent` | 4.5:1 | 11.09 | 13.17 | 9.72 | 9.75 |
| `on-accent` | `accent-hover` | 4.5:1 | 9.91 | 11.87 | 8.18 | 8.12 |
| `on-danger` | `danger` | 4.5:1 | 4.85 | 4.85 | 6.03 | 6.03 |
| `ink` | `accent` | 4.5:1 | 14.92 | 14.27 | 10.95 | 10.76 |
| `success-ink` | `success-soft` | 4.5:1 | 6.65 | 6.54 | 8.73 | 8.75 |
| `warning-ink` | `warning-soft` | 4.5:1 | 6.71 | 6.65 | 8.96 | 8.96 |
| `danger-ink` | `danger-soft` | 4.5:1 | 6.35 | 6.35 | 8.29 | 8.29 |
| `info-ink` | `info-soft` | 4.5:1 | 6.89 | 7.31 | 7.91 | 8.53 |
| `neutral-ink` | `neutral-soft` | 4.5:1 | 7.18 | 7.12 | 7.72 | 7.88 |
| `success` | `surface` | 3:1 | 4.36 | 4.36 | 7.78 | 7.84 |
| `warning` | `surface` | 3:1 | 3.80 | 3.80 | 8.03 | 8.09 |
| `danger` | `surface` | 3:1 | 4.85 | 4.85 | 5.76 | 5.81 |
| `info` | `surface` | 3:1 | 5.06 | 4.84 | 6.10 | 7.26 |
| `accent-strong` | `surface` | 3:1 | 5.43 | 4.66 | 7.21 | 8.05 |
| `focus-ring` | `surface` | 3:1 | 5.43 | 4.66 | 7.21 | 8.05 |
| `chart-bar` | `surface` | 3:1 | 3.13 | 3.29 | 4.45 | 5.33 |
| `chart-bar-active` | `surface` | 3:1 | 7.11 | 6.55 | 10.67 | 11.99 |
| `chart-1` | `surface` | 3:1 | 5.43 | 4.66 | 5.25 | 5.61 |
| `chart-2` | `surface` | 3:1 | 3.22 | 3.22 | 5.42 | 5.46 |
| `chart-3` | `surface` | 3:1 | 3.43 | 4.80 | 5.84 | 5.29 |
| `chart-4` | `surface` | 3:1 | 6.99 | 6.99 | 3.42 | 3.45 |
| `chart-5` | `surface` | 3:1 | 3.13 | 3.31 | 3.86 | 4.16 |
| `focus-ring` | `canvas` | 3:1 | 4.84 | 4.15 | 8.03 | 8.87 |
| `focus-ring` | `surface-sunken` | 3:1 | 4.98 | 4.27 | 6.68 | 7.50 |
| `risk-a` | `surface` | 3:1 | 5.16 | 5.16 | 7.74 | 7.80 |
| `ink` | `risk-a-soft` | 4.5:1 | 15.79 | 14.94 | 12.88 | 12.82 |
| `risk-b` | `surface` | 3:1 | 3.51 | 3.51 | 8.63 | 8.70 |
| `ink` | `risk-b-soft` | 4.5:1 | 15.98 | 15.11 | 12.97 | 12.91 |
| `risk-c` | `surface` | 3:1 | 3.42 | 3.42 | 9.33 | 9.41 |
| `ink` | `risk-c-soft` | 4.5:1 | 16.28 | 15.40 | 12.94 | 12.87 |
| `risk-d` | `surface` | 3:1 | 3.73 | 3.73 | 8.02 | 8.09 |
| `ink` | `risk-d-soft` | 4.5:1 | 15.66 | 14.82 | 13.43 | 13.37 |
| `risk-e` | `surface` | 3:1 | 5.44 | 5.44 | 6.47 | 6.52 |
| `ink` | `risk-e-soft` | 4.5:1 | 15.23 | 14.40 | 14.42 | 14.35 |

## Type

Family `sans` = Geist Variable (Fontsource `@fontsource-variable/geist`, OFL), weights 100–900. All money styles add `font-variant-numeric: tabular-nums` (class `amn-num`).

| Style | Size / line | Weight | Tracking | Use |
|---|---|---|---|---|
| `page-title` | 44px / 48px | 600 | -0.035em | The one large title on the canvas per page (PageHeader). 32/36 below 768px. |
| `title-lg` | 28px / 34px | 600 | -0.02em | Campaign name, modal titles, empty-state headlines. |
| `title` | 20px / 26px | 600 | -0.015em | Card titles (Card header, ChartFrame, Table panel). |
| `heading` | 16px / 22px | 600 | -0.01em | Sub-sections inside a card, sheet section titles, row primary text. |
| `body-lg` | 17px / 26px | 400 | -0.005em | Lead paragraphs, risk explanation summaries. |
| `body` | 15px / 22px | 400 | 0 | Default UI text, table cells, form values. |
| `body-strong` | 15px / 22px | 500 | 0 | Emphasis in body, row primary labels, button labels. |
| `small` | 13px / 18px | 400 | 0 | Secondary lines, help text, table headers, tooltips. |
| `small-strong` | 13px / 18px | 500 | 0 | Status pills, Filters pill, tab labels, chips. |
| `caption` | 11px / 14px | 500 | 0.06em | Uppercase overlines and the role under the profile name. Use sparingly; always ink-muted. |
| `money-hero` | 40px / 44px | 600 | -0.03em | The headline figure of a dashboard (portfolio value, outstanding balance). Tabular figures. |
| `money-lg` | 28px / 32px | 600 | -0.02em | StatCard values, FundingRing centre. Tabular figures. |
| `money` | 15px / 22px | 500 | 0 | Amounts in tables and lists. Tabular figures, right-aligned. |
| `money-sm` | 13px / 18px | 500 | 0 | Deltas, chart tooltips, axis values. Tabular figures. |

## Spacing

| Token | Value | Use |
|---|---|---|
| `space-0-5` | 2px | Hairline gaps: bar spacers, icon-to-badge nudges. |
| `space-1` | 4px | Icon-to-text in pills; segmented-control inset. |
| `space-2` | 8px | Tight stacks: label to input, title to subtitle. |
| `space-3` | 12px | Gaps inside controls; button icon gap; chip rows. |
| `space-4` | 16px | Default gap between related items; table cell x-padding. |
| `space-5` | 20px | Grid gutter on mobile; card padding on mobile. |
| `space-6` | 24px | Grid gutter between tiles; table row y-padding x2. |
| `space-7` | 28px | Card padding (desktop). Generous on purpose. |
| `space-8` | 32px | Section gap inside a page; page padding on tablet. |
| `space-10` | 40px | Page padding (desktop); gap from page title to first row of tiles. |
| `space-12` | 48px | Large separations; empty-state vertical padding. |
| `space-16` | 64px | Hero breathing room. |

## Radius

| Token | Value | Use |
|---|---|---|
| `radius-xs` | 8px | Checkboxes, tiny chips, skeleton text lines. |
| `radius-sm` | 12px | Inputs, selects, small icon buttons, tooltip on mobile. |
| `radius-md` | 16px | Buttons (non-pill), menus, floating tooltip card, toasts. |
| `radius-lg` | 20px | Table header pill, inset panels inside cards, nav pill. |
| `radius-xl` | 24px | Cards and tiles (default), nav rail, modals. |
| `radius-2xl` | 28px | Large hero tiles and bottom sheets (top corners). |
| `radius-pill` | 999px | Status pills, Filters pill, segmented controls, avatars, chart bars. |

## Shadow

| Token | Light (CL, SL) | Dark (CD, SD) | Use |
|---|---|---|---|
| `shadow-card` | CL `0 1px 2px rgba(17, 24, 39, 0.04), 0 8px 28px -6px rgba(17, 24, 39, 0.07)`<br>SL `0 1px 2px rgba(9, 35, 40, 0.04), 0 8px 28px -6px rgba(9, 35, 40, 0.07)` | `inset 0 1px 0 rgba(255, 255, 255, 0.04), 0 8px 28px -6px rgba(0, 0, 0, 0.55)` | Resting tiles: cards, nav rail, table panels. Very soft and diffuse; no border. |
| `shadow-card-hover` | CL `0 2px 4px rgba(17, 24, 39, 0.05), 0 18px 40px -10px rgba(17, 24, 39, 0.14)`<br>SL `0 2px 4px rgba(9, 35, 40, 0.05), 0 18px 40px -10px rgba(9, 35, 40, 0.14)` | `inset 0 1px 0 rgba(255, 255, 255, 0.06), 0 18px 40px -10px rgba(0, 0, 0, 0.7)` | Interactive tiles on hover, paired with a 2px lift. |
| `shadow-float` | CL `0 4px 12px rgba(17, 24, 39, 0.08), 0 1px 3px rgba(17, 24, 39, 0.06)`<br>SL `0 4px 12px rgba(9, 35, 40, 0.08), 0 1px 3px rgba(9, 35, 40, 0.06)` | `0 0 0 1px rgba(255, 255, 255, 0.06), 0 8px 20px rgba(0, 0, 0, 0.5)` | Chart tooltip card, menus, profile chip menu, toasts. |
| `shadow-overlay` | CL `0 24px 64px -12px rgba(17, 24, 39, 0.25)`<br>SL `0 24px 64px -12px rgba(9, 35, 40, 0.25)` | `0 0 0 1px rgba(255, 255, 255, 0.06), 0 24px 64px -12px rgba(0, 0, 0, 0.8)` | Modals and sheets above the scrim. |
| `shadow-pill` | CL `0 1px 2px rgba(17, 24, 39, 0.06)`<br>SL `0 1px 2px rgba(9, 35, 40, 0.06)` | `0 1px 2px rgba(0, 0, 0, 0.4)` | Segmented-control thumb and switch knob. |

## Motion

### Springs (Motion for React)

| Token | `transition` | CSS equivalent | Use |
|---|---|---|---|
| `spring.press` | `{ type: "spring", visualDuration: 0.16, bounce: 0.0 }` | `duration-spring-press` 300ms + `easing-spring-press` | Button and card press (scale to 0.97) and release. |
| `spring.snappy` | `{ type: "spring", visualDuration: 0.26, bounce: 0.12 }` | `duration-spring-snappy` 403ms + `easing-spring-snappy` | Sliding indicators: nav pill, tab underline, segmented thumb, toggles. The only spring with visible (tiny) bounce. |
| `spring.smooth` | `{ type: "spring", visualDuration: 0.3, bounce: 0.0 }` | `duration-spring-smooth` 517ms + `easing-spring-smooth` | Entrances and layout: page and card entry, hover lift, modal/sheet scale-in, toast slide. |
| `spring.number` | `{ type: "spring", visualDuration: 0.45, bounce: 0.0 }` | `duration-spring-number` 734ms + `easing-spring-number` | Money figures rolling to a new value. |
| `spring.fill` | `{ type: "spring", visualDuration: 0.7, bounce: 0.0 }` | `duration-spring-fill` 1135ms + `easing-spring-fill` | Progress rings and bars filling on first view. Longer on purpose: the fill is the information. |

### Durations

| Token | Value | Use |
|---|---|---|
| `duration-instant` | `0ms` | Reduced-motion replacement for any transform animation. |
| `duration-fast` | `160ms` | Hover colour changes, opacity fades, tooltip show/hide. |
| `duration-base` | `240ms` | Default UI transition (ease-out entrances). |
| `duration-slow` | `320ms` | Mode and theme cross-fade of all colour tokens; skeleton fade-out. |
| `duration-stagger` | `30ms` | Delay between staggered siblings (cards on page entry). |
| `duration-shimmer` | `1400ms` | One pass of the skeleton shimmer. |
| `duration-spring-press` | `300ms` | Settle time of the press spring (visualDuration 0.16s, bounce 0.0) when it is written as CSS with easing-spring-press. |
| `duration-spring-snappy` | `403ms` | Settle time of the snappy spring (visualDuration 0.26s, bounce 0.12) when it is written as CSS with easing-spring-snappy. |
| `duration-spring-smooth` | `517ms` | Settle time of the smooth spring (visualDuration 0.3s, bounce 0.0) when it is written as CSS with easing-spring-smooth. |
| `duration-spring-number` | `734ms` | Settle time of the number spring (visualDuration 0.45s, bounce 0.0) when it is written as CSS with easing-spring-number. |
| `duration-spring-fill` | `1135ms` | Settle time of the fill spring (visualDuration 0.7s, bounce 0.0) when it is written as CSS with easing-spring-fill. |

### Easings

| Token | Value | Use |
|---|---|---|
| `easing-out` | `cubic-bezier(0.22, 1, 0.36, 1)` | Entrances, fades and anything without a spring: decelerate into place. |
| `easing-in` | `cubic-bezier(0.4, 0, 1, 1)` | Exits only (toast dismiss, modal close), at duration-fast. |
| `easing-standard` | `cubic-bezier(0.2, 0, 0, 1)` | Colour cross-fades (mode and theme switch). |
| `easing-spring-press` | `linear(0, 0.112, 0.305, 0.491, 0.647, 0.759, 0.839, 0.894, 0.932, 0.956, 0.972, 0.982, 0.989, 0.993, 0.995, 0.997, 0.998, 0.999, 1)` | Button and card press (scale to 0.97) and release. CSS form of the Motion spring; use with duration-spring-press. |
| `easing-spring-snappy` | `linear(0, 0.081, 0.246, 0.425, 0.585, 0.713, 0.811, 0.882, 0.93, 0.961, 0.98, 0.992, 0.998, 1.001, 1.002, 1.003, 1.002, 1.002, 1)` | Sliding indicators: nav pill, tab underline, segmented thumb, toggles. The only spring with visible (tiny) bounce. CSS form of the Motion spring; use with duration-spring-snappy. |
| `easing-spring-smooth` | `linear(0, 0.094, 0.268, 0.448, 0.598, 0.717, 0.803, 0.866, 0.909, 0.939, 0.96, 0.973, 0.983, 0.989, 0.993, 0.995, 0.997, 0.998, 1)` | Entrances and layout: page and card entry, hover lift, modal/sheet scale-in, toast slide. CSS form of the Motion spring; use with duration-spring-smooth. |
| `easing-spring-number` | `linear(0, 0.085, 0.249, 0.419, 0.568, 0.687, 0.778, 0.844, 0.893, 0.926, 0.95, 0.966, 0.977, 0.985, 0.99, 0.993, 0.996, 0.997, 1)` | Money figures rolling to a new value. CSS form of the Motion spring; use with duration-spring-number. |
| `easing-spring-fill` | `linear(0, 0.083, 0.246, 0.415, 0.564, 0.683, 0.775, 0.842, 0.89, 0.925, 0.949, 0.965, 0.977, 0.984, 0.99, 0.993, 0.995, 0.997, 1)` | Progress rings and bars filling on first view. Longer on purpose: the fill is the information. CSS form of the Motion spring; use with duration-spring-fill. |

## Blur

| Token | Value | Use |
|---|---|---|
| `blur-backdrop` | `12px` | backdrop-filter blur behind modals and sheets. |
| `blur-nav` | `16px` | Mobile bottom bar over scrolling content (with 80% surface). |

## Z-index

| Token | Value | Use |
|---|---|---|
| `z-nav` | `20` | Nav rail and mobile bottom bar. |
| `z-header` | `30` | Sticky page header on scroll. |
| `z-overlay` | `40` | Scrim, modals, sheets. |
| `z-toast` | `50` | Toasts, above everything. |
| `z-tooltip` | `60` | Tooltips and chart tooltip cards. |

## Scale and lift

| Token | Value | Use |
|---|---|---|
| `scale-press` | `0.97` | Pressed buttons and pressable cards. |
| `lift-hover` | `-2px` | translateY of a hovering interactive card. |
