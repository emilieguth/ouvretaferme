/*
 * Le geste de la frise à fenêtre (`util-brush`) : glisser la fenêtre, tirer un de ses bords, ou les pousser au
 * clavier d'un pas. MainBrush ne sait que la piste, le nombre de pas, la fenêtre et sa largeur minimale ; ce qu'est un
 * pas, ce que la fenêtre fait défiler et où elle se garde appartiennent à l'écran.
 *
 * Un écran s'inscrit par `MainBrush.register(sélecteur, écran)`, le sélecteur d'un ancêtre de sa frise, et fournit :
 * - brushRead(), qui rend `{steps, min, from, shown}`, ou null tant que la frise ne se manipule pas ;
 * - brushMove(from, shown), à chaque image d'un geste et à chaque flèche : `shown` est un entier dans [min, steps], et
 *   `from`, dans [0, steps - shown], n'est pas arrondi pendant un glissé, pour un défilement continu ;
 * - brushEnd(from, shown, resized), au lâcher et après chaque flèche, `resized` disant si `shown` a changé.
 *
 * Les écouteurs sont délégués une fois sur `document` : ils valent pour toute frise présente ou à venir, y compris dans
 * une réponse ajax.
 */
class MainBrush {

	static screens = new Map();

	static gesture = null;
	static pointer = null;
	static frame = null;

	static register(selector, screen) {
		this.screens.set(selector, screen);
	}

	/**
	 * L'écran inscrit dont le sélecteur contient la frise, et la frise qu'il lit.
	 */
	static find(node) {

		for(const [selector, screen] of this.screens) {

			if(node.closest(selector) === null) {
				continue;
			}

			const state = screen.brushRead();

			return (state === null) ? null : {screen, state};

		}

		return null;

	}

	static clamp(state, from, shown) {

		shown = Math.max(Math.min(state.min, state.steps), Math.min(state.steps, Math.round(shown)));
		from = Math.max(0, Math.min(state.steps - shown, from));

		return {from, shown};

	}

	/**
	 * Le geste sur la frise commence : la piste se mesure ici, une fois, et plus dans la boucle. Un bord tire la
	 * fenêtre, la fenêtre se glisse là où on l'a prise, et ailleurs sur la piste elle vient se centrer sous le pointeur.
	 */
	static grab(e, track) {

		// Un second doigt posé pendant un geste ne le reprend pas
		if(this.gesture !== null) {
			return;
		}

		const found = this.find(track);

		if(found === null) {
			return;
		}

		const {screen, state} = found;
		const box = track.getBoundingClientRect();
		const edge = e.target.closest('.util-brush-edge');
		const at = (e.clientX - box.left) / box.width * state.steps;

		let mode = 'move';
		let offset = state.shown / 2;

		if(edge !== null) {
			mode = edge.classList.contains('util-brush-start') ? 'start' : 'end';
			track.closest('.util-brush').dataset.brushActive = '';
		} else if(e.target.closest('.util-brush-window') !== null) {
			offset = at - state.from;
		}

		this.gesture = {screen, state, mode, offset, at, left: box.left, width: box.width, from: state.from, shown: state.shown, track, id: e.pointerId};

		// Le pointeur capturé ne quitte plus la piste : ses mouvements s'écoutent sur elle, le temps du geste
		track.setPointerCapture(e.pointerId);
		track.addEventListener('pointermove', this.moved);
		track.addEventListener('pointerup', this.released);
		track.addEventListener('pointercancel', this.released);
		track.addEventListener('lostpointercapture', this.released);

		if(mode === 'move') {
			this.drag(e.clientX);
		}

	}

	static moved = e => MainBrush.drag(e.clientX);
	static released = () => MainBrush.release();

	/**
	 * Le pointeur bouge : sa position est gardée, et la fenêtre suit à l'image suivante, une fois par image.
	 */
	static drag(x) {

		if(this.gesture === null) {
			return;
		}

		this.pointer = x;

		if(this.frame !== null) {
			return;
		}

		this.frame = requestAnimationFrame(() => {
			this.frame = null;
			this.follow();
		});

	}

	/**
	 * La fenêtre posée à la dernière position du pointeur.
	 */
	static follow() {

		const gesture = this.gesture;

		if(gesture === null) {
			return;
		}

		const {state} = gesture;
		const at = (this.pointer - gesture.left) / gesture.width * state.steps;

		// Un bord se tire du chemin parcouru depuis la prise, et non de la position du pointeur : la poignée est hors
		// de la fenêtre, et une fenêtre étroite est dessinée plus large que ses pas
		const moved = at - gesture.at;

		let window;

		switch(gesture.mode) {

			case 'move' :
				window = this.clamp(state, Math.max(0, Math.min(state.steps, at)) - gesture.offset, gesture.shown);
				break;

			case 'end' :
				window = this.clamp(state, gesture.from, Math.min(Math.round(gesture.shown + moved), Math.floor(state.steps - gesture.from + 0.000001)));
				break;

			case 'start' : {
				const end = gesture.from + gesture.shown;
				const shown = Math.max(state.min, Math.min(state.steps, Math.round(gesture.shown - moved), Math.floor(end + 0.000001)));
				window = this.clamp(state, end - shown, shown);
				break;
			}

		}

		gesture.state = {...state, from: window.from, shown: window.shown};
		gesture.screen.brushMove(window.from, window.shown);

	}

	static release() {

		if(this.gesture === null) {
			return;
		}

		// Un geste rapide relâché avant l'image suivante pose d'abord la dernière position du pointeur
		if(this.frame !== null) {
			cancelAnimationFrame(this.frame);
			this.frame = null;
			this.follow();
		}

		const gesture = this.gesture;
		this.gesture = null;

		gesture.track.removeEventListener('pointermove', this.moved);
		gesture.track.removeEventListener('pointerup', this.released);
		gesture.track.removeEventListener('pointercancel', this.released);
		gesture.track.removeEventListener('lostpointercapture', this.released);

		const brush = gesture.track.closest('.util-brush');

		if(brush !== null && 'brushActive' in brush.dataset) {
			delete brush.dataset.brushActive;
		}

		if(gesture.track.hasPointerCapture(gesture.id)) {
			gesture.track.releasePointerCapture(gesture.id);
		}

		gesture.screen.brushEnd(gesture.state.from, gesture.state.shown, gesture.state.shown !== gesture.shown);

	}

	/**
	 * Au clavier, une flèche glisse la fenêtre d'un pas, ou avance et recule d'un pas le bord qui a le focus.
	 */
	static press(e, target) {

		const direction = (e.key === 'ArrowRight') ? 1 : ((e.key === 'ArrowLeft') ? -1 : 0);

		if(direction === 0) {
			return;
		}

		const found = this.find(target);

		if(found === null) {
			return;
		}

		e.preventDefault();

		const {screen, state} = found;
		const from = Math.round(state.from);
		const shown = state.shown;

		let window;

		if(target.classList.contains('util-brush-start')) {
			const next = Math.max(0, Math.min(from + shown - state.min, from + direction));
			window = this.clamp(state, next, from + shown - next);
		} else if(target.classList.contains('util-brush-end')) {
			window = this.clamp(state, from, Math.min(state.steps - from, shown + direction));
		} else {
			window = this.clamp(state, from + direction, shown);
		}

		screen.brushMove(window.from, window.shown);
		screen.brushEnd(window.from, window.shown, window.shown !== shown);

	}

}

document.delegateEventListener('pointerdown', '.util-brush-track', function(e) {

	if(e.button !== 0) {
		return;
	}

	MainBrush.grab(e, this);

});

document.delegateEventListener('keydown', ':is(.util-brush-window, .util-brush-edge)', function(e) {

	// Le bord a le focus dans la fenêtre : la flèche qui lui revient ne la glisse pas en plus
	if(e.target !== this) {
		return;
	}

	MainBrush.press(e, this);

});
