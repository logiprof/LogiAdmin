/* LogiPDF : lecteur PDF (PDF.js) pour les leçons et pages. */
(function () {
	'use strict';
	if (!window.pdfjsLib || !window.LogiPDF) return;
	window.pdfjsLib.GlobalWorkerOptions.workerSrc = window.LogiPDF.worker;

	function setup(box) {
		if (box.dataset.ready) return;
		box.dataset.ready = '1';
		const view = box.querySelector('[data-view]');
		const pageLabel = box.querySelector('[data-page]');
		const src = box.dataset.src;
		let doc = null;
		let zoom = 1;
		let pages = [];
		let current = 1;

		function fail() {
			view.innerHTML = '<p class="logipdf-error">' + window.LogiPDF.error + ' <a href="' + src + '" target="_blank" rel="noopener">' + window.LogiPDF.open + '</a></p>';
		}

		function render(p) {
			if (p.rendering || p.scale === zoom) return;
			p.rendering = true;
			doc.getPage(p.n).then(function (page) {
				const base = page.getViewport({ scale: 1 });
				const width = Math.max(200, view.clientWidth - 24) * zoom;
				const scale = width / base.width;
				const vp = page.getViewport({ scale: scale });
				const ratio = Math.min(window.devicePixelRatio || 1, 2);
				const canvas = document.createElement('canvas');
				canvas.width = Math.floor(vp.width * ratio);
				canvas.height = Math.floor(vp.height * ratio);
				canvas.style.width = Math.floor(vp.width) + 'px';
				canvas.style.height = Math.floor(vp.height) + 'px';
				const ctx = canvas.getContext('2d');
				return page.render({ canvasContext: ctx, viewport: vp, transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null }).promise.then(function () {
					p.el.innerHTML = '';
					p.el.style.minHeight = '';
					p.el.appendChild(canvas);
					p.scale = zoom;
				});
			}).catch(function () {}).then(function () { p.rendering = false; });
		}

		function sizePlaceholders() {
			if (!doc) return;
			doc.getPage(1).then(function (page) {
				const base = page.getViewport({ scale: 1 });
				const width = Math.max(200, view.clientWidth - 24) * zoom;
				const h = base.height * (width / base.width);
				pages.forEach(function (p) {
					if (p.scale !== zoom) p.el.style.minHeight = Math.floor(h) + 'px';
					p.el.style.width = Math.floor(width) + 'px';
				});
			});
		}

		function updateLabel() {
			if (pageLabel && doc) pageLabel.textContent = current + ' / ' + doc.numPages;
		}

		function goTo(n) {
			n = Math.min(Math.max(1, n), pages.length);
			const p = pages[n - 1];
			if (p) view.scrollTo({ top: p.el.offsetTop - view.offsetTop - 8, behavior: 'smooth' });
		}

		const io = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
			entries.forEach(function (en) {
				if (!en.isIntersecting) return;
				const p = pages[Number(en.target.dataset.n) - 1];
				if (p) render(p);
			});
		}, { root: view, rootMargin: '600px 0px' }) : null;

		view.addEventListener('scroll', function () {
			const top = view.scrollTop + view.clientHeight / 3;
			for (let i = 0; i < pages.length; i++) {
				const el = pages[i].el;
				if (el.offsetTop - view.offsetTop <= top) current = i + 1;
			}
			updateLabel();
		}, { passive: true });

		box.addEventListener('click', function (e) {
			const b = e.target.closest('[data-act]');
			if (!b || !doc) return;
			e.preventDefault();
			const act = b.dataset.act;
			if (act === 'prev') goTo(current - 1);
			if (act === 'next') goTo(current + 1);
			if (act === 'in' || act === 'out') {
				zoom = Math.min(3, Math.max(0.5, Math.round((zoom + (act === 'in' ? 0.25 : -0.25)) * 100) / 100));
				sizePlaceholders();
				pages.forEach(function (p) { p.scale = null; });
				if (!io) pages.forEach(render);
				else pages.forEach(function (p) { io.unobserve(p.el); io.observe(p.el); });
			}
			if (act === 'full') {
				const fs = document.fullscreenElement || document.webkitFullscreenElement;
				if (fs) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
				else if (box.requestFullscreen) box.requestFullscreen();
				else if (box.webkitRequestFullscreen) box.webkitRequestFullscreen();
				else box.classList.toggle('is-full');
			}
		});
		document.addEventListener('fullscreenchange', function () {
			setTimeout(function () { pages.forEach(function (p) { p.scale = null; }); sizePlaceholders(); pages.forEach(function (p) { if (io) { io.unobserve(p.el); io.observe(p.el); } else render(p); }); }, 150);
		});

		window.pdfjsLib.getDocument({ url: src, withCredentials: true }).promise.then(function (d) {
			doc = d;
			view.innerHTML = '';
			for (let n = 1; n <= d.numPages; n++) {
				const el = document.createElement('div');
				el.className = 'logipdf-page';
				el.dataset.n = n;
				view.appendChild(el);
				pages.push({ n: n, el: el, scale: null });
			}
			sizePlaceholders();
			updateLabel();
			if (io) pages.forEach(function (p) { io.observe(p.el); });
			else pages.forEach(render);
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
