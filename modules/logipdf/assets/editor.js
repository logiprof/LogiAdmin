/* LogiPDF : bloc « PDF (LogiPDF) » de l'éditeur. */
(function (wp) {
	if (!wp || !wp.blocks || !wp.element) return;
	var el = wp.element.createElement;
	var be = wp.blockEditor || wp.editor;
	var C = wp.components;
	var SSR = wp.serverSideRender;

	wp.blocks.registerBlockType('logiadmin/pdf', {
		apiVersion: 2,
		title: 'PDF (LogiPDF)',
		description: 'Affiche un PDF de la médiathèque, page par page, avec zoom et plein écran.',
		icon: 'media-document',
		category: 'media',
		keywords: ['pdf', 'document', 'logipdf'],
		attributes: {
			id: { type: 'number', default: 0 },
			url: { type: 'string', default: '' },
			height: { type: 'number', default: 0 },
			download: { type: 'boolean', default: true },
			title: { type: 'string', default: '' }
		},
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = be.useBlockProps ? be.useBlockProps() : {};
			var pick = el(be.MediaUploadCheck, null, el(be.MediaUpload, {
				allowedTypes: ['application/pdf'],
				value: a.id,
				onSelect: function (m) { set({ id: m.id, url: m.url, title: a.title || m.title || '' }); },
				render: function (o) { return el(C.Button, { variant: a.url ? 'secondary' : 'primary', onClick: o.open }, a.url ? 'Changer de PDF' : 'Choisir un PDF'); }
			}));
			var panel = el(be.InspectorControls, null, el(C.PanelBody, { title: 'Réglages du PDF' },
				el(C.TextControl, { label: 'Titre affiché', value: a.title, onChange: function (v) { set({ title: v }); } }),
				el(C.RangeControl, { label: 'Hauteur (px, 0 = automatique)', value: a.height, min: 0, max: 2000, step: 50, onChange: function (v) { set({ height: v || 0 }); } }),
				el(C.ToggleControl, { label: 'Bouton de téléchargement', checked: !!a.download, onChange: function (v) { set({ download: v }); } })
			));
			if (!a.url) {
				return el('div', blockProps, panel, el(C.Placeholder, { icon: 'media-document', label: 'PDF (LogiPDF)', instructions: 'Choisissez un PDF de la médiathèque ou envoyez-en un.' }, pick));
			}
			return el('div', blockProps, panel,
				el('div', { style: { display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '8px' } }, pick, el('span', { style: { opacity: 0.7 } }, a.url.split('/').pop())),
				SSR ? el(SSR, { block: 'logiadmin/pdf', attributes: a }) : el('p', null, a.url)
			);
		},
		save: function () { return null; }
	});
})(window.wp);
