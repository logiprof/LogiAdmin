/* Menu admin : interface plein écran (glisser-déposer, recherche, aperçu des groupes). */
(function ($) {
	'use strict';

	$(function () {
		var $form = $('[data-amm-board]');
		var dirty = false;

		function setDirty() {
			if (dirty) return;
			dirty = true;
			$('[data-amm-dirty], [data-amm-cancel]').prop('hidden', false);
		}

		function refresh() {
			$('.amm-col').each(function () {
				var $col = $(this);
				var n = $col.find('.amm-list > .amm-card').not('.amm-card--group').length;
				$col.find('[data-amm-count]').text(n);
				$col.toggleClass('is-empty', $col.hasClass('amm-col--group') && n === 0);
			});
			$('[data-amm-group-count]').each(function () {
				var id = $(this).attr('data-amm-group-count');
				var n = $('.amm-list[data-group="' + id + '"] > .amm-card').length;
				$(this).text(n ? n + (n > 1 ? ' outils' : ' outil') : 'vide : n’apparaît pas');
			});
		}

		if ($form.length) {
			if (window.matchMedia && window.matchMedia('(hover: none)').matches) {
				$('.amm-board').addClass('is-touch');
			}
			// Glisser-déposer : une entrée de groupe reste dans le menu principal.
			var $lists = $('.amm-list');
			if ($.fn.sortable) {
				$lists.sortable({
					connectWith: '.amm-list',
					items: '> .amm-card',
					cancel: 'select, option, input, a',
					placeholder: 'amm-placeholder',
					tolerance: 'pointer',
					cursorAt: { left: 24, top: 20 },
					receive: function (event, ui) {
						if (ui.item.hasClass('amm-card--group') && $(this).data('group') !== 'principal') {
							$(ui.sender).sortable('cancel');
							return;
						}
						ui.item.find('[data-amm-placement]').val($(this).data('group'));
					},
					update: function () {
						setDirty();
						refresh();
					}
				});
			}

			// Liste « Placer dans » : la carte change de colonne.
			$form.on('change', '[data-amm-placement]', function () {
				var $card = $(this).closest('.amm-card');
				var $target = $('.amm-list[data-group="' + $(this).val() + '"]');
				if ($target.length) {
					$card.hide().appendTo($target).fadeIn(180);
					$card.addClass('is-match');
					window.setTimeout(function () { $card.removeClass('is-match'); }, 900);
					$card[0].scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
				}
				setDirty();
				refresh();
			});

			// Recherche.
			$('[data-amm-search]').on('input', function () {
				var q = (this.value || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
				var first = null;
				$('.amm-card').each(function () {
					var hit = !q || String($(this).data('search')).indexOf(q) !== -1;
					$(this).toggleClass('is-hidden-search', !hit).toggleClass('is-match', !!q && hit);
					if (q && hit && !first) first = this;
				});
				if (first) first.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
			});

			$('[data-amm-cancel]').on('click', function () {
				dirty = false;
				window.location.reload();
			});

			$form.on('submit', function () { dirty = false; });
			$('[data-amm-sortie], .amm-nav a').on('click', function (e) {
				if (dirty && !window.confirm('Vos changements ne sont pas enregistrés. Quitter quand même ?')) {
					e.preventDefault();
				}
			});
			window.addEventListener('beforeunload', function (e) {
				if (dirty) { e.preventDefault(); e.returnValue = ''; }
			});

			refresh();
		}

		// Groupes : aperçu du nom, de l'icône et de la couleur.
		$('[data-amm-group-form]').each(function () {
			var $f = $(this);
			$f.on('input', '[data-amm-title]', function () {
				$f.find('[data-amm-title-preview]').text(this.value || 'Nouveau groupe');
			});
			$f.on('change', 'input[name="icone"]', function () {
				$f.find('[data-amm-icon-preview]').attr('class', 'dashicons ' + this.value);
			});
			$f.on('change', 'input[name="couleur"]', function () {
				$f.removeClass('amm-color-vert amm-color-anthracite amm-color-jaune amm-color-blanc').addClass('amm-color-' + this.value);
			});
		});
	});
})(jQuery);
