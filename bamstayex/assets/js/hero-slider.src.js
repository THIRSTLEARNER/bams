import * as THREE from "three";
import gsap from "gsap";

/* WebGL displacement slider — ported from the original React/Three/GSAP component. */
const vertexShader = `
  varying vec2 vUv;
  void main() {
    vUv = uv;
    gl_Position = projectionMatrix * modelViewMatrix * vec4( position, 1.0 );
  }
`;

const fragmentShader = `
  varying vec2 vUv;
  uniform sampler2D currentImage;
  uniform sampler2D nextImage;
  uniform float dispFactor;

  void main() {
    vec2 uv = vUv;
    float intensity = 0.6;
    vec4 orig1 = texture2D(currentImage, uv);
    vec4 orig2 = texture2D(nextImage, uv);

    vec4 _currentImage = texture2D(currentImage, vec2(uv.x, uv.y + dispFactor * (orig2 * intensity)));
    vec4 _nextImage = texture2D(nextImage, vec2(uv.x, uv.y + (1.0 - dispFactor) * (orig1 * intensity)));

    gl_FragColor = mix(_currentImage, _nextImage, dispFactor);
  }
`;

const section = document.querySelector(".hero-section");
if (section) {
    const mount = section.querySelector("[data-hero-slider]");
    const fallbackSlides = [...section.querySelectorAll(".hero-slide")];
    const sources = fallbackSlides.map((img) => img.currentSrc || img.src);
    const textTargets = [...section.querySelectorAll("[data-hero-animate]")];
    const interval = Number(section.dataset.heroInterval || 3000);
    const autoPlay = section.dataset.heroAutoplay !== "false";
    const accent = section.dataset.heroAccent || "#e9bdd0";
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    if (mount && sources.length > 1 && sources.length === fallbackSlides.length) {
        section.style.setProperty("--hero-accent", accent);

        /* Loading overlay */
        const loader = document.createElement("div");
        loader.className = "hero-slider-loader";
        loader.setAttribute("aria-hidden", "true");
        loader.innerHTML = '<span class="hero-slider-loader-line"><span></span></span>';
        document.body.appendChild(loader);

        /* Pagination */
        const pagination = document.createElement("div");
        pagination.className = "hero-slider-pagination";
        pagination.setAttribute("aria-label", "Hero slideshow pagination");
        const pageButtons = sources.map((_, index) => {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "hero-slider-page";
            button.setAttribute("aria-label", `Show slide ${index + 1}`);
            button.innerHTML =
                `<span class="hero-slider-page-number">0${index + 1}</span>` +
                `<span class="hero-slider-page-line"></span>`;
            pagination.appendChild(button);
            return button;
        });
        section.appendChild(pagination);

        let width = mount.clientWidth;
        let height = mount.clientHeight;
        const scene = new THREE.Scene();
        const camera = new THREE.OrthographicCamera(width / -2, width / 2, height / 2, height / -2, 1, 1000);
        camera.position.z = 1;

        let renderer;
        try {
            renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
        } catch (error) {
            loader.remove();
            pagination.remove();
        }

        if (renderer) {
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
            renderer.setSize(width, height);
            mount.appendChild(renderer.domElement);

            const loaderTexture = new THREE.TextureLoader();
            loaderTexture.crossOrigin = "anonymous";

            const promises = sources.map((image) => new Promise((resolve) => {
                loaderTexture.load(image, (texture) => {
                    texture.magFilter = THREE.LinearFilter;
                    texture.minFilter = THREE.LinearFilter;
                    resolve(texture);
                }, undefined, () => resolve(null));
            }));

            Promise.all(promises).then((textures) => {
                if (textures.some((texture) => !texture)) {
                    loader.remove();
                    pagination.remove();
                    renderer.domElement.remove();
                    return;
                }
                const usable = textures;

                if (window.bamstayHeroFallbackTimer) {
                    window.clearInterval(window.bamstayHeroFallbackTimer);
                    window.bamstayHeroFallbackTimer = null;
                }

                const material = new THREE.ShaderMaterial({
                    uniforms: {
                        dispFactor: { value: 0.0 },
                        currentImage: { value: usable[0] },
                        nextImage: { value: usable[0] },
                    },
                    vertexShader,
                    fragmentShader,
                    transparent: true,
                });
                const mesh = new THREE.Mesh(new THREE.PlaneGeometry(width, height), material);
                scene.add(mesh);
                section.classList.add("webgl-ready");
                loader.classList.add("is-hidden");

                let activeIndex = 0;
                let isAnimating = false;
                let timer = null;

                const updatePagination = () => {
                    pageButtons.forEach((button, index) => {
                        button.classList.toggle("is-active", index === activeIndex);
                        button.disabled = isAnimating;
                    });
                };
                updatePagination();

                const goTo = (index) => {
                    if (isAnimating || index === activeIndex || !usable[index]) return;
                    isAnimating = true;
                    activeIndex = index;
                    updatePagination();

                    material.uniforms.nextImage.value = usable[index];

                    const timeline = gsap.timeline();
                    if (reducedMotion) {
                        material.uniforms.currentImage.value = usable[index];
                        material.uniforms.dispFactor.value = 0;
                        isAnimating = false;
                        updatePagination();
                        return;
                    }

                    timeline.to(textTargets, {
                        y: -30,
                        opacity: 0,
                        duration: 0.4,
                        ease: "power2.in",
                        stagger: 0.05,
                    });

                    gsap.to(material.uniforms.dispFactor, {
                        duration: 1.4,
                        value: 1,
                        ease: "expo.inOut",
                        onUpdate: renderOnce,
                        onComplete: () => {
                            material.uniforms.currentImage.value = usable[index];
                            material.uniforms.dispFactor.value = 0;
                            isAnimating = false;
                            updatePagination();
                        },
                    });

                    timeline.fromTo(textTargets,
                        { y: 30, opacity: 0 },
                        { y: 0, opacity: 1, duration: 0.7, ease: "power2.out", stagger: 0.1 },
                        "-=0.4"
                    );
                };

                pageButtons.forEach((button, index) => button.addEventListener("click", () => goTo(index)));

                if (autoPlay && !reducedMotion) {
                    const schedule = () => {
                        timer = window.setTimeout(() => {
                            goTo((activeIndex + 1) % usable.length);
                            schedule();
                        }, interval);
                    };
                    schedule();
                }

                // Render only when the image actually changes — no idle GPU work.
                let renderFrame = 0;
                const renderOnce = () => {
                    if (renderFrame) return;
                    renderFrame = window.requestAnimationFrame(() => {
                        renderFrame = 0;
                        renderer.render(scene, camera);
                    });
                };
                renderOnce();

                const handleResize = () => {
                    const newWidth = mount.clientWidth;
                    const newHeight = mount.clientHeight;
                    renderer.setSize(newWidth, newHeight);
                    camera.left = newWidth / -2;
                    camera.right = newWidth / 2;
                    camera.top = newHeight / 2;
                    camera.bottom = newHeight / -2;
                    camera.updateProjectionMatrix();
                    mesh.geometry.dispose();
                    mesh.geometry = new THREE.PlaneGeometry(newWidth, newHeight);
                    renderOnce();
                };
                window.addEventListener("resize", handleResize);

                window.addEventListener("pagehide", () => {
                    if (renderFrame) window.cancelAnimationFrame(renderFrame);
                    if (timer) window.clearTimeout(timer);
                    renderer.dispose();
                }, { once: true });
            });
        }
    }
}
