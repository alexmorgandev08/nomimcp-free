---
name: astra-read
title: Read the Astra theme's colours and page headers
description: Use when asked about the colours of a site that runs the Astra theme, or about one of its Astra Pro page headers.
---
# Read the Astra theme's colours and page headers

These tools read Astra. None of them changes a colour, a palette or a page header. When the user wants a change, say what to change and where: the user makes it in the Customizer (Global > Colors), or in Astra Pro's Page Headers screen.

## Colours

`astra_get_color_palette` lists the nine global colours in use (and any custom colours after them). By Astra's convention position 1 is the brand colour, 2 its hover shade, 3 headings, 4 body text, 5 to 7 backgrounds and borders, 8 and 9 extras. Use the CSS variable (`var(--ast-global-color-0)` for position 1) in anything you build, so a later palette change reaches it.

Astra also keeps four saved palettes (Default, Style 2, Style 3, Dark), listed under `palettes` with their colours; `palette_in_use` says which one the site uses, and `presets` names the ready-made sets (Oak, Lily, Dark …) the Customizer can fill a palette from.

## Page headers (Astra Pro)

`astra_get_page_header` reads one page header of Astra Pro's older Page Headers module by its `header_id`: its layout and design settings, where it shows (`location`, `exclusion`) and for which users.
