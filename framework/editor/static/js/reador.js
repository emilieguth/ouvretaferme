document.delegateEventListener('click', 'a[data-action="figure-extend"]', function(e) {

	const figureId = this.getAttribute('data-figure');
	const figureSelector = qs(figureId);

	const media = this.firstParent('div.editor-media');

	media.qs('div.reador-cut-link').remove();
	media.insertAdjacentHTML('afterend', Reador.cut[figureId][1]);

	const instanceId = '#'+ figureSelector.parentElement.id;

	Reador.reorganizeInstance(instanceId);

});

class Reador {

	static cut = {};

	static reorganize() {

		document.body.qsa('div.reador', reador => Reador.reorganizeInstance(reador));

	};

	static reorganizeInstance(instanceId) {

		qsa(instanceId +' figure[data-interactive="true"]', figureSelector => {

			if(figureSelector.childNodes.filter('.editor-media').length === 0) {
				return;
			}

			new GalleryEditor(figureSelector, {
				container: '.editor-media',
				onReorganized: () => ReaditorFigure.reorganize(figureSelector)
			}).listenResize();

			Reador.linkCut(figureSelector);

		});

	};

	static linkCut(figureSelector) {

		const cut = parseInt(figureSelector.getAttribute('data-cut'));

		if(cut > 0) {

			const mediaSelector = figureSelector.childNodes.filter('.editor-media:last-child')[0];
			const cutLink = Reador.cut['#'+ figureSelector.id][0];

			mediaSelector.insertAdjacentHTML('beforeend', cutLink);


		}

		figureSelector.removeAttribute('data-cut');

	};

	static saveCut(figureId, figureCut) {
		Reador.cut[figureId] = figureCut;
	}

}
