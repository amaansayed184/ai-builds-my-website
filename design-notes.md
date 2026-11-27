# Design notes

What to borrow from the reference sites, and what to leave. Re-implement the ideas;
never copy proprietary code. Motion must never hurt readability, and every animation
must respect `prefers-reduced-motion`.

## Sources studied

### React Bits — https://reactbits.dev/get-started/introduction

- 217 components in five groups: Text Animations (33), Animations (38), Components (48),
  Micro (34), Backgrounds (64).
- Installed individually through the shadcn CLI, e.g.
  `npx shadcn@latest add @react-bits/SplitText-TS-TW`. The suffix picks the flavour
  (`JS-CSS`, `JS-TW`, `TS-CSS`, `TS-TW`) — this project is TypeScript + Tailwind, so `TS-TW`.
- **Licence:** MIT + Commons Clause. Free for personal and commercial use _inside_ an app;
  you may not resell or redistribute the components themselves. Fine for this project.
- Useful candidates: `SplitText`, `BlurText`, `CountUp` for the landing page;
  `SpotlightCard` for site cards on the dashboard; a restrained `Backgrounds` piece
  (e.g. `Topography` or `GradientWaves`) behind the hero.

### Godly — https://godly.design/hero/

A curated gallery of hero sections rather than a single design. Recurring patterns
worth borrowing: one huge display headline (often 4–7 words) with a single accent word,
a short supporting sentence capped at ~60 characters per line, one primary CTA beside a
quiet secondary link, and generous vertical rhythm (roughly 80–120px between blocks).
Product screenshots float on a soft gradient rather than sitting in a hard frame.

### Free Frontend GSAP — https://freefrontend.com/gsap-js/

A library of GSAP demos (scroll reveals, text splitting, parallax, horizontal scroll).
For generated business sites the useful subset is small: fade-and-rise on section entry,
a stagger across cards, and a subtle parallax on the hero image. Implement with
`IntersectionObserver` + `gsap.from`, and skip everything when
`matchMedia('(prefers-reduced-motion: reduce)')` matches.

### HorizonX, DesignRocket, MotionSites

Referenced for overall visual direction rather than specific components: dark or
off-white canvas with a single saturated accent, large geometric headings with tight
letter-spacing, thin dividers instead of heavy cards, and motion that only confirms an
action (scroll into view, hover lift) instead of decorating everything.

## Concrete plan for this project

**Builder app (Phases 2, 8)**

- Type scale: one display size for page titles, one for section titles, body 15–16px.
- Dashboard: sites as cards with a status badge; hover lift only, no entrance animation.
- Landing page: `SplitText` headline, one background shader, `SpotlightCard` for the
  three "how it works" steps.
- Loading states: skeleton blocks, not spinners, so layout never jumps.

**Generated public sites (Phases 7, 8)**

- Section rhythm: hero → about → services/prices → gallery → hours & contact → footer.
- Blade templates only; no React on public pages. One small GSAP CDN script.
- Motion budget: max three animated patterns per site (hero reveal, section fade-up,
  card stagger), all under 600ms, all disabled for reduced motion.
- Typography pairs: one display face + one neutral sans; body line-height 1.6,
  measure capped at ~70 characters.

**Rules**

- No autoplaying carousels, no scroll-jacking, no text that animates on every scroll.
- Contrast: body text at least 4.5:1 on its background.
- Images: always `width`/`height` set to avoid layout shift; `alt` text required.
