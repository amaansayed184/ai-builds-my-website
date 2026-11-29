import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

/**
 * Scroll reveals for the public page.
 *
 * Elements are visible by default; this only animates them in, so the page
 * still reads correctly if JavaScript never runs. Motion is skipped entirely
 * for visitors who ask for reduced motion.
 */
gsap.registerPlugin(ScrollTrigger);

const reducedMotion = window.matchMedia(
    '(prefers-reduced-motion: reduce)',
).matches;

if (!reducedMotion) {
    document
        .querySelectorAll<HTMLElement>('[data-reveal]')
        .forEach((section) => {
            const items = Array.from(
                section.querySelectorAll<HTMLElement>('[data-reveal-item]'),
            );

            if (items.length === 0) {
                return;
            }

            gsap.from(items, {
                y: 26,
                opacity: 0,
                duration: 0.8,
                ease: 'power2.out',
                stagger: 0.08,
                scrollTrigger: {
                    trigger: section,
                    start: 'top 82%',
                    once: true,
                },
            });
        });
}
