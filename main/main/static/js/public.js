class MainPublic {

	static delay = 20000;

	static timers = new Map();

	static start(node) {

		this.stop(node);

		this.timers.set(node, setInterval(() => {

			// Une navigation ajax détache le bloc sans rien signaler : le minuteur
			// s'arrête de lui-même plutôt que de tourner sur un noeud orphelin.
			if(node.isConnected === false) {
				this.stop(node);
				return;
			}

			this.select(node, this.getPosition(node) + 1);

		}, this.delay));

	}

	static stop(node) {

		if(this.timers.has(node)) {
			clearInterval(this.timers.get(node));
			this.timers.delete(node);
		}

	}

	static choose(dot) {

		const node = dot.closest('.feature-block-screenshots');

		// Un choix manuel vaut prise de contrôle du bloc : la rotation ne reprend pas.
		this.stop(node);
		this.select(node, parseInt(dot.dataset.screenshot));

	}

	static getPosition(node) {
		return [...node.qsa('.feature-block-img')].findIndex(image => image.classList.contains('selected'));
	}

	static select(node, position) {

		const images = [...node.qsa('.feature-block-img')];
		const dots = [...node.qsa('.util-carousel-dots > button')];

		const selected = ((position % images.length) + images.length) % images.length;

		images.forEach((image, key) => image.classList.toggle('selected', key === selected));
		dots.forEach((dot, key) => dot.classList.toggle('selected', key === selected));

	}

}
