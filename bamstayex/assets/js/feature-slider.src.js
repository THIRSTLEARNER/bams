import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

const wrapper = document.querySelector('[data-feature-shifter]');
if (wrapper) {
    const track = wrapper.querySelector('.feature-shifter-track');
    const panels = gsap.utils.toArray('.feature-panel', track);
    const desktop = window.matchMedia('(min-width: 768px)');

    ScrollTrigger.matchMedia({
        '(min-width: 768px)': () => {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const tween = gsap.to(panels, {
                xPercent: -100 * (panels.length - 1),
                ease: 'none',
                scrollTrigger: {
                    trigger: wrapper,
                    start: 'top top',
                    pin: true,
                    scrub: true,
                    end: () => '+=' + (panels.length - 1) * wrapper.offsetWidth,
                    invalidateOnRefresh: true,
                },
            });
            return () => tween.kill();
        },
    });
}
