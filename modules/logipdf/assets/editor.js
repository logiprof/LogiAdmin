/* LogiPDF : bloc « PDF (LogiPDF) » de l'éditeur, avec ses réglages d'affichage. */
(function (wp) {
	if (!wp || !wp.blocks || !wp.element) return;
	var el = wp.element.createElement;
	var be = wp.blockEditor || wp.editor;
	var C = wp.components;
	var SSR = wp.serverSideRender;
	var site = (window.LogiPDF && window.LogiPDF.site) || {};

	function siteLabel(map, v) { return 'Réglage du site (' + (map[v] || v) + ')'; }
	var ZOOM = { width: 'ajusté à la largeur', page: 'page entière' };
	var MODE = { scroll: 'défilement', single: 'une page à la fois' };
	var BAR = { top: 'en haut', bottom: 'en bas', hidden: 'masquée' };
	var DL = { auto: 'oui, sauf PDF sécurisés', '1': 'toujours', '0': 'jamais' };
	var YN = { '1': 'oui', '0': 'non' };
	var AL = { center: 'centré', left: 'à gauche' };
	function opts(map, cur) {
		var o = [{ label: siteLabel(map, cur), value: '' }];
		Object.keys(map).forEach(function (k) { o.push({ label: map[k].charAt(0).toUpperCase() + map[k].slice(1), value: k }); });
		return o;
	}

	wp.blocks.registerBlockType('logiadmin/pdf', {
		apiVersion: 2,
		title: 'PDF (LogiPDF)',
		description: 'Affiche un PDF de la médiathèque, avec ses réglages d’affichage.',
		icon: 'media-document',
		category: 'media',
		keywords: ['pdf', 'document', 'logipdf'],
		attributes: {
			id: { type: 'number', default: 0 },
			url: { type: 'string', default: '' },
			title: { type: 'string', default: '' },
			height: { type: 'number', default: 0 },
			width: { type: 'number', default: 0 },
			zoom: { type: 'string', default: '' },
			mode: { type: 'string', default: '' },
			toolbar: { type: 'string', default: '' },
			download: { type: 'string', default: '' },
			fullscreen: { type: 'string', default: '' },
			name: { type: 'string', default: '' },
			align: { type: 'string', default: '' }
		},
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = be.useBlockProps ? be.useBlockProps() : {};
			var zoomPct = /^\d+$/.test(a.zoom || '');
			var pick = el(be.MediaUploadCheck, null, el(be.MediaUpload, {
				allowedTypes: ['application/pdf'],
				value: a.id,
				onSelect: function (m) { set({ id: m.id, url: m.url, title: a.title || m.title || '' }); },
				render: function (o) { return el(C.Button, { variant: a.url ? 'secondary' : 'primary', onClick: o.open }, a.url ? 'Changer de PDF' : 'Choisir un PDF'); }
			}));
			var panel = el(be.InspectorControls, null,
				el(C.PanelBody, { title: 'PDF' },
					el(C.TextControl, { label: 'Titre affiché dans la barre', value: a.title, onChange: function (v) { set({ title: v }); } }),
					el(C.SelectControl, { label: 'Afficher le titre', value: a.name, options: opts(YN, site.name), onChange: function (v) { set({ name: v }); } })
				),
				el(C.PanelBody, { title: 'Taille' },
					el(C.RangeControl, { label: 'Hauteur (px) — 0 : ' + (site.height ? 'réglage du site, ' + site.height + ' px' : 'automatique'), value: a.height, min: 0, max: 2000, step: 50, onChange: function (v) { set({ height: v || 0 }); } }),
					el(C.RangeControl, { label: 'Largeur maximale (px) — 0 : ' + (site.width ? 'réglage du site, ' + site.width + ' px' : 'toute la largeur'), value: a.width, min: 0, max: 2000, step: 50, onChange: function (v) { set({ width: v || 0 }); } }),
					el(C.SelectControl, { label: 'Position', value: a.align, options: opts(AL, site.align), onChange: function (v) { set({ align: v }); } })
				),
				el(C.PanelBody, { title: 'Lecture' },
					el(C.SelectControl, { label: 'Zoom à l’ouverture', value: zoomPct ? 'pct' : a.zoom, options: opts(ZOOM, /^\d+$/.test(site.zoom || '') ? site.zoom + ' %' : site.zoom).concat([{ label: 'Taille fixe (%)', value: 'pct' }]), onChange: function (v) { set({ zoom: v === 'pct' ? '100' : v }); } }),
					zoomPct ? el(C.RangeControl, { label: 'Taille (%)', value: parseInt(a.zoom, 10), min: 50, max: 300, step: 10, onChange: function (v) { set({ zoom: String(v || 100) }); } }) : null,
					el(C.SelectControl, { label: 'Pages', value: a.mode, options: opts(MODE, site.mode), onChange: function (v) { set({ mode: v }); } })
				),
				el(C.PanelBody, { title: 'Barre d’outils' },
					el(C.SelectControl, { label: 'Barre', value: a.toolbar, options: opts(BAR, site.toolbar), onChange: function (v) { set({ toolbar: v }); } }),
					el(C.SelectControl, { label: 'Bouton Télécharger', value: a.download, options: opts(DL, site.download), onChange: function (v) { set({ download: v }); } }),
					el(C.SelectControl, { label: 'Bouton Plein écran', value: a.fullscreen, options: opts(YN, site.fullscreen), onChange: function (v) { set({ fullscreen: v }); } })
				)
			);
			if (!a.url) {
				return el('div', blockProps, panel, el(C.Placeholder, { icon: 'media-document', label: 'PDF (LogiPDF)', instructions: 'Choisissez un PDF de la médiathèque ou envoyez-en un. Les réglages d’affichage sont dans la barre latérale.' }, pick));
			}
			return el('div', blockProps, panel,
				el('div', { style: { display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '8px' } }, pick, el('span', { style: { opacity: 0.7 } }, a.url.split('/').pop())),
				SSR ? el(SSR, { block: 'logiadmin/pdf', attributes: a }) : el('p', null, a.url)
			);
		},
		save: function () { return null; }
	});
})(window.wp);
