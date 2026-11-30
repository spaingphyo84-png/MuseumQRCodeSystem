      // ---------- Static UI strings ----------
      const ui = {
        mm: {
          related: "ဆက်စပ် ပြပွဲပစ္စည်းများ",
          details: "အသေးစိတ်",
          footer: "ရန်ကုန်အမျိုးသားပြတိုက်",
          titleSuffix: "– ပြပွဲပစ္စည်း",
          credit: "ကွန်ပျူတာတက္ကသိုလ် (ပြည်)မှ ဖန်တီးထားသည်။",
          skip: "မူလအကြောင်းအရာသို့",
          lightbox: "ပုံအပြည့်အစုံ",
          image: "ပုံ",
          pause: "ဆလိုက်ရှိုး ခေတ္တရပ်ရန်",
          play: "ဆလိုက်ရှိုး ပြန်ဖွင့်ရန်",
          spec: {
            category: "အမျိုးအစား",
            material: "ပြုလုပ်ထားသည့် ပစ္စည်း",
            period: "ခေတ်ကာလ",
            discovery: "တွေ့ရှိကာလ",
            note: "မှတ်ချက်",
            dimensions: "အတိုင်းအတာ",
            length: "အလျား",
            width: "အနံ",
            height: "အမြင့်",
            diameter: "အချင်း",
            weight: "အလေးချိန်",
            origin: "မူလဇာတိ",
          },
        },
        en: {
          related: "Related exhibits",
          details: "Details",
          footer: "Yangon National Museum",
          titleSuffix: "– Exhibit",
          credit: "Developed by University of Computer Studies, Pyay",
          skip: "Skip to content",
          lightbox: "Full image",
          image: "Image",
          pause: "Pause slideshow",
          play: "Play slideshow",
          spec: {
            category: "Type",
            material: "Material",
            period: "Period",
            discovery: "Discovery period",
            note: "Note",
            dimensions: "Dimensions",
            length: "Length",
            width: "Width",
            height: "Height",
            diameter: "Diameter",
            weight: "Weight",
            origin: "Origin",
          },
        },
      };

      const MY_DIGITS = ["၀", "၁", "၂", "၃", "၄", "၅", "၆", "၇", "၈", "၉"];
      function toMyDigits(value) {
        return String(value).replace(/\d/g, (d) => MY_DIGITS[Number(d)]);
      }
      function counterLabel(i, total) {
        return lang === "mm"
          ? `${toMyDigits(i)} / ${toMyDigits(total)}`
          : `${i} / ${total}`;
      }

      const STORAGE_KEY = "museum-lang";
      const reduceMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)",
      ).matches;

      let lang = localStorage.getItem(STORAGE_KEY) || "mm";
      let currentId = 1;
      let trackedId = 0;
      let currentImages = [];
      let slideCount = 0;
      let index = 0;
      let timer = null;
      let resumeTimer = null;
      let userPaused = false;
      let dragMoved = false;
      let lightboxIndex = 0;
      let lastFocus = null;

      const MIN_ZOOM = 1;
      const MAX_ZOOM = 4;
      let zoom = 1;
      let panX = 0;
      let panY = 0;
      let panning = false;
      let pStartX = 0;
      let pStartY = 0;
      let pPanX = 0;
      let pPanY = 0;
      let pinchStartDist = 0;
      let pinchStartZoom = 1;
      let swipeStartX = 0;
      let swipeStartY = 0;
      let swipeActive = false;
      const pointers = new Map();

      const track = document.getElementById("track");
      const dotsBox = document.getElementById("dots");
      const counter = document.getElementById("counter");
      const carousel = document.getElementById("carousel");
      const autoplayBtn = document.getElementById("autoplay-toggle");
      const relatedBox = document.getElementById("related");
      const titleEl = document.getElementById("exhibit-title");
      const descEl = document.getElementById("exhibit-desc");
      const specsEl = document.getElementById("specs");
      const detailsHeading = document.getElementById("details-heading");
      const lightbox = document.getElementById("lightbox");
      const lbImg = document.getElementById("lightbox-img");
      const lbClose = document.getElementById("lightbox-close");
      const lbPrev = document.getElementById("lightbox-prev");
      const lbNext = document.getElementById("lightbox-next");
      const lbZoomIn = document.getElementById("lightbox-zoom-in");
      const lbZoomOut = document.getElementById("lightbox-zoom-out");
      const lbCounter = document.getElementById("lightbox-counter");
      const lbZoomReset = document.getElementById("lightbox-zoom-reset");

      // ---------- Skeleton-aware media element ----------
      function makeMedia(src, alt, className) {
        const wrap = document.createElement("div");
        wrap.className = className + " skeleton";

        const img = document.createElement("img");
        img.alt = alt;
        img.decoding = "async";
        if (className === "thumb") img.loading = "lazy";

        const done = () => wrap.classList.remove("skeleton");
        img.addEventListener("load", done);
        img.addEventListener("error", done);
        img.src = src;

        wrap.appendChild(img);
        return wrap;
      }

      // ---------- Carousel ----------
      function buildCarousel(images, alt) {
        stop();
        track.innerHTML = "";
        dotsBox.innerHTML = "";
        currentImages = images;
        slideCount = images.length;
        index = 0;

        images.forEach((src, i) => {
          const slide = makeMedia(
            src,
            `${alt} — ${ui[lang].image} ${counterLabel(i + 1, images.length)}`,
            "slide",
          );
          const img = slide.querySelector("img");
          if (i === 0) img.setAttribute("fetchpriority", "high");
          else img.loading = "lazy";
          track.appendChild(slide);

          const dot = document.createElement("button");
          dot.type = "button";
          dot.setAttribute(
            "aria-label",
            `${ui[lang].image} ${counterLabel(i + 1, images.length)}`,
          );
          dot.addEventListener("click", () => {
            go(i);
            resumeLater();
          });
          dotsBox.appendChild(dot);
        });

        dotsBox.style.display = slideCount > 1 ? "" : "none";
        counter.style.display = slideCount > 1 ? "" : "none";
        updateAutoplayButton();
        go(0);
        start();
      }

      function go(i) {
        if (!slideCount) return;
        index = (i + slideCount) % slideCount;
        track.style.transform = `translateX(-${index * 100}%)`;
        [...dotsBox.children].forEach((d, j) =>
          d.classList.toggle("active", j === index),
        );
        counter.textContent = counterLabel(index + 1, slideCount);
      }
      function move(step) {
        go(index + step);
      }

      function start() {
        if (reduceMotion || userPaused) return;
        stop();
        timer = setInterval(() => go(index + 1), 5000);
      }
      function stop() {
        if (timer) {
          clearInterval(timer);
          timer = null;
        }
      }
      function pause() {
        stop();
        clearTimeout(resumeTimer);
      }
      function resumeLater() {
        if (reduceMotion || userPaused) return;
        stop();
        clearTimeout(resumeTimer);
        resumeTimer = setTimeout(start, 8000);
      }

      function updateAutoplayButton() {
        autoplayBtn.hidden = reduceMotion || slideCount < 2;
        autoplayBtn.setAttribute("aria-pressed", String(userPaused));
        autoplayBtn.setAttribute(
          "aria-label",
          ui[lang][userPaused ? "play" : "pause"],
        );
      }

      function setUserPaused(paused) {
        userPaused = paused;
        clearTimeout(resumeTimer);
        stop();
        if (!userPaused) start();
        updateAutoplayButton();
      }

      autoplayBtn.addEventListener("click", () => {
        setUserPaused(!userPaused);
      });

      // ---------- Full-image viewer ----------
      function updateLightboxCounter() {
        lbCounter.textContent = counterLabel(
          lightboxIndex + 1,
          currentImages.length,
        );
      }

      function applyZoom() {
        lbImg.style.transform = `translate(${panX}px, ${panY}px) scale(${zoom})`;
        lbImg.classList.toggle("zoomed", zoom > 1);
        lbZoomReset.hidden = zoom === 1;
      }

      function clampPan() {
        const maxX = ((zoom - 1) * lbImg.clientWidth) / 2;
        const maxY = ((zoom - 1) * lbImg.clientHeight) / 2;
        panX = Math.max(-maxX, Math.min(maxX, panX));
        panY = Math.max(-maxY, Math.min(maxY, panY));
      }

      function setZoom(next) {
        zoom = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, next));
        if (zoom === 1) {
          panX = 0;
          panY = 0;
        }
        clampPan();
        applyZoom();
      }

      function resetZoom() {
        zoom = 1;
        panX = 0;
        panY = 0;
        panning = false;
        pointers.clear();
        lbImg.classList.remove("dragging", "zoomed");
        applyZoom();
      }

      function pointerDistance() {
        const pts = [...pointers.values()];
        return Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y);
      }

      function openLightbox(i) {
        if (!currentImages.length) return;
        lastFocus = document.activeElement;
        lightboxIndex = i;
        lbPrev.hidden = lbNext.hidden = currentImages.length < 2;
        resetZoom();
        updateLightboxCounter();
        lbImg.src = currentImages[lightboxIndex];
        lbImg.alt = titleEl.textContent;
        lightbox.hidden = false;
        document.body.style.overflow = "hidden";
        pause();
        lbClose.focus();
      }

      function showLightboxImage(step) {
        if (!currentImages.length) return;
        lightboxIndex =
          (lightboxIndex + step + currentImages.length) % currentImages.length;
        resetZoom();
        updateLightboxCounter();
        lbImg.src = currentImages[lightboxIndex];
        lbImg.alt = titleEl.textContent;
      }

      function closeLightbox() {
        if (lightbox.hidden) return;
        lightbox.hidden = true;
        resetZoom();
        lbImg.removeAttribute("src");
        document.body.style.overflow = "";
        resumeLater();
        if (lastFocus && typeof lastFocus.focus === "function")
          lastFocus.focus();
        lastFocus = null;
      }

      // ---------- Related exhibits ----------
      function buildRelated() {
        relatedBox.innerHTML = "";
        ((exhibits[currentId] && exhibits[currentId].related) || [])
          .forEach((id) => {
            const ex = exhibits[id];
            const data = ex[lang];

            const card = document.createElement("a");
            card.className = "related-card";
            card.href = `?id=${id}`;
            card.dataset.id = String(id);

            const thumb = makeMedia(ex.images[0], data.title, "thumb");
            const label = document.createElement("span");
            label.textContent = data.title;

            card.appendChild(thumb);
            card.appendChild(label);
            relatedBox.appendChild(card);
          });
      }

      // ---------- Object details (spec list) ----------
      const SPEC_ORDER = [
        "category",
        "material",
        "period",
        "discovery",
        "note",
        "dimensions",
        "origin",
      ];
      const MEASURE_ORDER = [
        "length",
        "width",
        "height",
        "diameter",
        "weight",
      ];
      function appendMeasurements(specs) {
        const parts = MEASURE_ORDER.map((key) => {
          const value = specs[key]?.[lang];
          if (!value) return "";
          const label = ui[lang].spec[key];
          return lang === "mm" ? `${label} ${value}` : `${label}: ${value}`;
        }).filter(Boolean);
        if (parts.length === 0) return 0;

        const dt = document.createElement("dt");
        dt.textContent = ui[lang].spec.dimensions;

        const dd = document.createElement("dd");
        const text = document.createElement("p");
        text.className = "spec-measurements-text";
        text.textContent = parts.join(lang === "mm" ? "၊ " : " · ");
        dd.appendChild(text);

        specsEl.appendChild(dt);
        specsEl.appendChild(dd);
        return parts.length;
      }

      function renderSpecs(ex) {
        specsEl.innerHTML = "";
        const specs = ex.specs || {};
        let count = 0;
        SPEC_ORDER.forEach((key) => {
          if (key === "dimensions") {
            count += appendMeasurements(specs);
            return;
          }
          const entry = specs[key];
          if (!entry) return;
          const value = entry[lang];
          if (!value) return;
          const dt = document.createElement("dt");
          dt.textContent = ui[lang].spec[key];
          const dd = document.createElement("dd");
          dd.textContent = value;
          specsEl.appendChild(dt);
          specsEl.appendChild(dd);
          count++;
        });
        // Custom attributes (staff-defined), always after the standard specs
        Object.keys(specs).forEach((key) => {
          if (!key.startsWith("custom:")) return;
          const entry = specs[key];
          const value = entry[lang] || entry.en;
          if (!value) return;
          const dt = document.createElement("dt");
          dt.textContent =
            entry.label_en !== undefined
              ? (lang === "mm" ? entry.label_mm || entry.label_en : entry.label_en)
              : key.slice("custom:".length);
          const dd = document.createElement("dd");
          dd.textContent = value;
          specsEl.appendChild(dt);
          specsEl.appendChild(dd);
          count++;
        });
        specsEl.hidden = count === 0;
        detailsHeading.hidden = count === 0;
      }

      // ---------- Render an exhibit ----------
      function render(id) {
        const ex = exhibits[id];
        if (!ex) return;
        currentId = id;
        const data = ex[lang];

        if (!lightbox.hidden) {
          lightbox.hidden = true;
          lbImg.removeAttribute("src");
          document.body.style.overflow = "";
        }

        titleEl.textContent = data.title;
        descEl.textContent = data.description;
        document.title = `${data.title} ${ui[lang].titleSuffix}`;

        renderSpecs(ex);
        buildCarousel(ex.images, data.title);
        buildRelated();
      }

      // ---------- Language ----------
      function setLang(next) {
        lang = next;
        localStorage.setItem(STORAGE_KEY, lang);
        document.documentElement.lang = lang;

        document.querySelectorAll("[data-i18n]").forEach((el) => {
          el.textContent = ui[lang][el.dataset.i18n];
        });

        const en = document.getElementById("btn-en");
        const mm = document.getElementById("btn-mm");
        en.classList.toggle("active", lang === "en");
        mm.classList.toggle("active", lang === "mm");
        en.setAttribute("aria-pressed", String(lang === "en"));
        mm.setAttribute("aria-pressed", String(lang === "mm"));
        lightbox.setAttribute("aria-label", ui[lang].lightbox);
        updateAutoplayButton();

        render(currentId);
      }

      // ---------- Interactions ----------
      carousel.addEventListener("mouseenter", pause);
      carousel.addEventListener("mouseleave", resumeLater);
      carousel.addEventListener("focusin", pause);
      carousel.addEventListener("focusout", resumeLater);
      document.addEventListener("visibilitychange", () => {
        if (document.hidden) pause();
        else resumeLater();
      });

      let startX = null;
      let startY = null;
      let dragEngaged = false;
      carousel.addEventListener("pointerdown", (e) => {
        if (!e.isPrimary) return;
        startX = e.clientX;
        startY = e.clientY;
        dragMoved = false;
        dragEngaged = false;
        pause();
      });
      window.addEventListener("pointermove", (e) => {
        if (startX === null || !e.isPrimary) return;
        const dx = e.clientX - startX;
        const dy = e.clientY - startY;
        if (!dragEngaged) {
          if (Math.abs(dx) > 10 && Math.abs(dx) > Math.abs(dy))
            dragEngaged = true;
          else return;
        }
        dragMoved = true;
        let offset = dx;
        if ((index === 0 && dx > 0) || (index === slideCount - 1 && dx < 0)) {
          offset = dx * 0.35; // rubber-band at the ends
        }
        track.classList.add("dragging");
        track.style.transform = `translateX(calc(${index * -100}% + ${offset}px))`;
      });
      window.addEventListener("pointerup", (e) => {
        if (startX === null) return;
        const dx = e.clientX - startX;
        track.classList.remove("dragging");
        if (dragEngaged || Math.abs(dx) > 10) {
          dragMoved = true;
          setTimeout(() => {
            dragMoved = false;
          }, 0);
          if (Math.abs(dx) > 60) {
            carousel.classList.add("has-swiped");
            move(dx < 0 ? 1 : -1);
          }
          else go(index); // snap back
        }
        startX = null;
        startY = null;
        dragEngaged = false;
        resumeLater();
      });
      window.addEventListener("pointercancel", () => {
        if (startX === null) return;
        track.classList.remove("dragging");
        go(index);
        startX = null;
        startY = null;
        dragEngaged = false;
        resumeLater();
      });

      // Tap a carousel image to view it full-size
      track.addEventListener("click", (e) => {
        if (dragMoved) return;
        const slide = e.target.closest(".slide");
        if (!slide) return;
        const i = [...track.children].indexOf(slide);
        if (i >= 0) openLightbox(i);
      });

      // Lightbox controls
      lbClose.addEventListener("click", closeLightbox);
      lbPrev.addEventListener("click", () => showLightboxImage(-1));
      lbNext.addEventListener("click", () => showLightboxImage(1));
      lbZoomIn.addEventListener("click", () => setZoom(zoom * 1.25));
      lbZoomOut.addEventListener("click", () => setZoom(zoom / 1.25));
      lbZoomReset.addEventListener("click", resetZoom);
      lightbox.addEventListener("click", (e) => {
        if (!e.target.closest("button, img")) closeLightbox();
      });

      // Zoom: wheel, double-tap, pinch and drag-to-pan
      lbImg.addEventListener(
        "wheel",
        (e) => {
          if (lightbox.hidden) return;
          e.preventDefault();
          setZoom(zoom * (e.deltaY < 0 ? 1.15 : 1 / 1.15));
        },
        { passive: false },
      );

      let lastTap = 0;
      lbImg.addEventListener("click", (e) => {
        const now = Date.now();
        if (now - lastTap < 300) {
          e.stopPropagation();
          setZoom(zoom > 1 ? 1 : 2.5);
          lastTap = 0;
        } else {
          lastTap = now;
        }
      });

      lbImg.addEventListener("pointerdown", (e) => {
        if (lightbox.hidden) return;
        pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (lbImg.setPointerCapture) {
          try {
            lbImg.setPointerCapture(e.pointerId);
          } catch (_) {}
        }
        if (pointers.size === 2) {
          pinchStartDist = pointerDistance();
          pinchStartZoom = zoom;
          panning = false;
          swipeActive = false;
          lbImg.classList.remove("dragging");
        } else if (pointers.size === 1) {
          if (zoom > 1) {
            panning = true;
            pStartX = e.clientX;
            pStartY = e.clientY;
            pPanX = panX;
            pPanY = panY;
            lbImg.classList.add("dragging");
          } else {
            swipeActive = true;
            swipeStartX = e.clientX;
            swipeStartY = e.clientY;
          }
        }
      });

      lbImg.addEventListener("pointermove", (e) => {
        if (!pointers.has(e.pointerId)) return;
        pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
        if (pointers.size === 2) {
          if (pinchStartDist > 0)
            setZoom(pinchStartZoom * (pointerDistance() / pinchStartDist));
        } else if (panning) {
          panX = pPanX + (e.clientX - pStartX);
          panY = pPanY + (e.clientY - pStartY);
          clampPan();
          applyZoom();
        }
      });

      function endPointer(e) {
        pointers.delete(e.pointerId);
        if (pointers.size < 2) pinchStartDist = 0;
        if (pointers.size === 0) {
          panning = false;
          lbImg.classList.remove("dragging");
        }
      }

      function handleSwipe(e) {
        if (!swipeActive) return;
        swipeActive = false;
        if (zoom > 1 || pointers.size !== 1) return;
        const dx = e.clientX - swipeStartX;
        const dy = e.clientY - swipeStartY;
        if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) {
          showLightboxImage(dx < 0 ? 1 : -1);
        }
      }

      lbImg.addEventListener("pointerup", (e) => {
        handleSwipe(e);
        endPointer(e);
      });
      lbImg.addEventListener("pointercancel", (e) => {
        swipeActive = false;
        endPointer(e);
      });

      document.addEventListener("keydown", (e) => {
        if (lightbox.hidden) return;
        if (e.key === "Escape") closeLightbox();
        else if (e.key === "ArrowLeft") showLightboxImage(-1);
        else if (e.key === "ArrowRight") showLightboxImage(1);
        else if (e.key === "+" || e.key === "=") setZoom(zoom * 1.25);
        else if (e.key === "-" || e.key === "_") setZoom(zoom / 1.25);
        else if (e.key === "0") resetZoom();
        else if (e.key === "Tab") {
          const focusables = [
            ...lightbox.querySelectorAll("button:not([hidden])"),
          ];
          if (!focusables.length) return;
          const first = focusables[0];
          const last = focusables[focusables.length - 1];
          if (!lightbox.contains(document.activeElement)) {
            e.preventDefault();
            first.focus();
          } else if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
          } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
          }
        }
      });

      relatedBox.addEventListener("click", (e) => {
        const card = e.target.closest(".related-card");
        if (!card) return;
        e.preventDefault();
        const id = Number(card.dataset.id);
        try {
          history.pushState({ id }, "", `?id=${id}`);
        } catch (_) {
          // file:// pages have a null origin – URL updates are not allowed there
        }
        trackView(id);
        render(id);
        window.scrollTo({ top: 0, behavior: reduceMotion ? "auto" : "smooth" });
      });

      window.addEventListener("popstate", () => {
        currentId = getIdFromUrl();
        trackView(currentId);
        render(currentId);
      });

      function getIdFromUrl() {
        const id = Number(new URLSearchParams(location.search).get("id"));
        return exhibits[id] ? id : FIRST_ID;
      }

      function trackView(id) {
        if (!id || id === trackedId) return;
        trackedId = id;
        fetch("track.php?id=" + id, { method: "POST", keepalive: true }).catch(() => {});
      }

      // ---------- Init ----------
      currentId = getIdFromUrl();
      trackedId = currentId;
      setLang(lang);
