/**
 * Chaque aperçu de la charte des PDF prend la hauteur de son contenu, et la garde quand la largeur change :
 * la même brique se rend sur 306 px à 1853 px et sur 555 px à 360 px, un cadre à hauteur fixe coupe l'une
 * ou laisse du blanc sous l'autre. --pdf-height reste la hauteur de départ, avant que le cadre ait chargé.
 *
 * On mesure le body du cadre avec ses marges réelles (la marge basse de 10 mm d'un document en fait partie),
 * puis on y ajoute ce que le cadre prend de plus que sa vue : bordure et barre horizontale éventuelle.
 * Un seul observateur suit les huit cadres : à chaque changement de largeur il mesure tous les cadres, puis les règle tous.
 */
class DesignPdf {

	static observer = null;

	// Le cadre de chaque body observé.
	static frames = new Map();

	static fitAll() {

		const heights = [];

		DesignPdf.frames.forEach((frame, body) => {

			// Une navigation ajax a retiré le cadre de la page.
			if(frame.isConnected === false) {

				DesignPdf.observer.unobserve(body);
				DesignPdf.frames.delete(body);
				return;

			}

			const content = body.getBoundingClientRect().height;

			// Un body de 0 px est un document pas encore mis en page : le cadre garde sa hauteur de départ.
			if(content > 0) {
				heights.push([frame, Math.ceil(content + frame.offsetHeight - body.ownerDocument.documentElement.clientHeight), frame.offsetHeight]);
			}

		});

		heights.forEach(([frame, height, current]) => {

			if(height !== current) {
				frame.style.height = height + 'px';
			}

		});

	}

	static watch(frame) {

		const doc = frame.contentDocument;

		// Un cadre qui vient d'être inséré montre d'abord son document vide, en `about:blank`, déjà complet : en mode quirks son body prend
		// la hauteur de la vue, ce que la garde des 0 px de fitAll() n'écarte pas. Le `load` de l'aperçu suit.
		if(doc === null || doc.body === null || doc.location.href === 'about:blank') {
			return;
		}

		DesignPdf.frames.forEach((other, body) => {

			if(other === frame) {

				DesignPdf.observer.unobserve(body);
				DesignPdf.frames.delete(body);

			}

		});

		DesignPdf.observer ??= new ResizeObserver(() => DesignPdf.fitAll());
		DesignPdf.observer.observe(doc.body);

		DesignPdf.frames.set(doc.body, frame);

		DesignPdf.fitAll();

	}

	static watchAll() {

		// Les cadres que la navigation ajax a retirés de la page ne restent pas dans la liste.
		DesignPdf.frames.forEach((frame, body) => {

			if(frame.isConnected === false) {

				DesignPdf.observer.unobserve(body);
				DesignPdf.frames.delete(body);

			}

		});

		document.querySelectorAll('iframe.design-pdf-frame').forEach(frame => {

			if(frame.contentDocument?.readyState === 'complete') {
				DesignPdf.watch(frame);
			}

		});

	}

}

document.addEventListener('load', event => {

	if(event.target instanceof HTMLIFrameElement && event.target.matches('.design-pdf-frame')) {
		DesignPdf.watch(event.target);
	}

}, true);

document.addEventListener('navigation.wakeup', () => DesignPdf.watchAll());

DesignPdf.watchAll();
