/* LogiPDF : lecteur PDF (PDF.js) pour les leçons et pages. */
(function () {
	'use strict';
	if (!window.pdfjsLib || !window.LogiPDF) return;
	window.pdfjsLib.GlobalWorkerOptions.workerSrc = window.LogiPDF.worker;
	const PT = 96 / 72; // taille réelle (100 %) : points PDF → pixels CSS

	function setup(box) {
		if (box.dataset.ready) return;
		box.dataset.ready = '1';
		const view = box.querySelector('[data-view]');
		const pageLabel = box.querySelector('[data-page]');
		const src = box.dataset.src;
		const single = box.dataset.mode === 'single';
		const startZoom = box.dataset.zoom || 'width';
		let fitMode = /^\d+$/.test(startZoom) ? 'pct' : startZoom; // width | page | pct
		let factor = fitMode === 'pct' ? Number(startZoom) / 100 : 1;
		let doc = null;
		let base = null; // taille de la page 1 à l'échelle 1
		let pages = [];
		let current = 1;
		let gen = 0;

		function fail() {
			view.innerHTML = '<p class="logipdf-error">' + window.LogiPDF.error + ' <a href="' + src + '" target="_blank" rel="noopener">' + window.LogiPDF.open + '</a></p>';
		}

		/* Largeur d'affichage d'une page, en pixels CSS. */
		function pageWidth() {
			const availW = Math.max(160, view.clientWidth - 24);
			if (fitMode === 'pct') return base.width * PT * factor;
			if (fitMode === 'page') {
				const availH = Math.max(160, view.clientHeight - 24);
				return Math.min(availW, availH * base.width / base.height) * factor;
			}
			return availW * factor;
		}

		function render(p) {
			if (p.rendering || p.gen === gen) return;
			p.rendering = true;
			const myGen = gen;
			doc.getPage(p.n).then(function (page) {
				const b = page.getViewport({ scale: 1 });
				const vp = page.getViewport({ scale: pageWidth() / b.width });
				const ratio = Math.min(window.devicePixelRatio || 1, 2);
				const canvas = document.createElement('canvas');
				canvas.width = Math.floor(vp.width * ratio);
				canvas.height = Math.floor(vp.height * ratio);
				canvas.style.width = Math.floor(vp.width) + 'px';
				canvas.style.height = Math.floor(vp.height) + 'px';
				return page.render({ canvasContext: canvas.getContext('2d'), viewport: vp, transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null }).promise.then(function () {
					if (myGen !== gen) return;
					p.el.innerHTML = '';
					p.el.style.minHeight = '';
					p.el.appendChild(canvas);
					p.gen = myGen;
				});
			}).catch(function () {}).then(function () { p.rendering = false; if (p.gen !== gen && isShown(p)) render(p); });
		}

		function isShown(p) { return !single || p.n === current; }

		function layout() {
			if (!doc) return;
			gen++;
			const w = pageWidth();
			const h = w * base.height / base.width;
			pages.forEach(function (p) {
				p.el.style.width = Math.floor(w) + 'px';
				if (p.gen !== gen) p.el.style.minHeight = Math.floor(h) + 'px';
				p.el.hidden = single && p.n !== current;
			});
			view.classList.toggle('is-wide', w > view.clientWidth - 24);
			if (single || !io) pages.filter(isShown).forEach(render);
			else pages.forEach(function (p) { io.unobserve(p.el); io.observe(p.el); });
		}

		function updateLabel() {
			if (pageLabel && doc) pageLabel.textContent = current + ' / ' + doc.numPages;
		}

		function goTo(n) {
			n = Math.min(Math.max(1, n), pages.length);
			if (single) {
				current = n;
				pages.forEach(function (p) { p.el.hidden = p.n !== current; });
				render(pages[n - 1]);
				view.scrollTop = 0;
				updateLabel();
				return;
			}
			const p = pages[n - 1];
			if (p) view.scrollTo({ top: p.el.offsetTop - view.offsetTop - 8, behavior: 'smooth' });
		}

		const io = !single && 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
			entries.forEach(function (en) {
				if (!en.isIntersecting) return;
				const p = pages[Number(en.target.dataset.n) - 1];
				if (p) render(p);
			});
		}, { root: view, rootMargin: '600px 0px' }) : null;

		view.addEventListener('scroll', function () {
			if (single) return;
			const top = view.scrollTop + view.clientHeight / 3;
			for (let i = 0; i < pages.length; i++) {
				if (pages[i].el.offsetTop - view.offsetTop <= top) current = i + 1;
			}
			updateLabel();
		}, { passive: true });

		view.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowRight' || e.key === 'PageDown') { if (single) { e.preventDefault(); goTo(current + 1); } }
			if (e.key === 'ArrowLeft' || e.key === 'PageUp') { if (single) { e.preventDefault(); goTo(current - 1); } }
		});

		box.addEventListener('click', function (e) {
			const b = e.target.closest('[data-act]');
			if (!b || !doc) return;
			e.preventDefault();
			const act = b.dataset.act;
			if (act === 'prev') goTo(current - 1);
			if (act === 'next') goTo(current + 1);
			if (act === 'in' || act === 'out') {
				factor = Math.min(4, Math.max(0.3, Math.round((factor * (act === 'in' ? 1.2 : 1 / 1.2)) * 100) / 100));
				layout();
			}
			if (act === 'fit') {
				// Alterne : largeur ↔ page entière.
				fitMode = fitMode === 'width' ? 'page' : 'width';
				factor = 1;
				layout();
			}
			if (act === 'full') {
				const fs = document.fullscreenElement || document.webkitFullscreenElement;
				if (fs) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
				else if (box.requestFullscreen) box.requestFullscreen();
				else if (box.webkitRequestFullscreen) box.webkitRequestFullscreen();
				else { box.classList.toggle('is-full'); setTimeout(layout, 100); }
			}
		});
		['fullscreenchange', 'webkitfullscreenchange'].forEach(function (ev) {
			document.addEventListener(ev, function () { setTimeout(layout, 150); });
		});
		let rt = null;
		window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (fitMode !== 'pct') layout(); }, 250); });

		window.pdfjsLib.getDocument({ url: src, withCredentials: true }).promise.then(function (d) {
			doc = d;
			return d.getPage(1).then(function (p1) {
				base = p1.getViewport({ scale: 1 });
				view.innerHTML = '';
				for (let n = 1; n <= d.numPages; n++) {
					const el = document.createElement('div');
					el.className = 'logipdf-page';
					el.dataset.n = n;
					view.appendChild(el);
					pages.push({ n: n, el: el, gen: -1 });
				}
				updateLabel();
				layout();
			});
		}).catch(fail);
	}

	function boot() { document.querySelectorAll('[data-logipdf]').forEach(setup); }
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
	// Contenus ajoutés après coup (aperçu de l'éditeur, onglets, chargement différé).
	if ('MutationObserver' in window) {
		let t = null;
		new MutationObserver(function () { clearTimeout(t); t = setTimeout(boot, 200); }).observe(document.documentElement, { childList: true, subtree: true });
	}
})();
