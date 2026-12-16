/*
 * Un `.util-carousel` : une diapositive à la fois, que le doigt ou le pavé fait glisser par le
 * défilement natif de la piste, à accroche (`component.css`). Le script ne fait que tenir les points
 * sous la piste et faire défiler jusqu'à celui qu'on touche : le geste est celui du navigateur.
 *
 * La position se lit au défilement, jamais au geste : points, doigt, pavé et clavier y passent tous.
 *
 * Deux chevrons peuvent remplacer les points, de part et d'autre du nom de la diapositive montrée
 * (`util-carousel-nav`), que chaque diapositive porte en `data-carousel-label`. La diapositive qui porte
 * `data-carousel-current` se montre d'abord, sauf sur un carrousel qui porte `data-carousel-key` : celui
 * qui le remplace sous la même clé reprend la diapositive qu'on regardait, retrouvée par son nom.
 */
class MainCarousel {

	static labels = new Map();

	static start(carousel) {

		const track = carousel.qs(':scope > .util-carousel-track');

		if(track === null) {
			return;
		}

		const key = carousel.dataset.carouselKey;
		const label = (key === undefined) ? undefined : this.labels.get(key);
		const kept = (label === undefined) ? null : Array.from(track.children).find(slide => slide.dataset.carouselLabel === label);

		// Une piste née hors de vue, dans un menu replié, n'a pas de largeur où défiler : elle gagne sa
		// diapositive au premier affichage (`update()`).
		carousel.carouselCurrent = kept ?? track.qs(':scope > [data-carousel-current]');

		// Deux clics rapprochés comptent depuis la diapositive demandée par le premier, et non depuis la
		// position lue en plein défilement, qui n'a pas encore quitté celle de départ. Une piste sortie de
		// l'intervalle entre les deux a été déplacée au doigt depuis, et se relit. L'intervalle se ferme à
		// l'arrivée sur la diapositive demandée, ou à l'arrêt en route que signale `scrollend` là où le
		// navigateur le connaît.
		let origin = null;
		let target = null;

		track.addEventListener('scrollend', () => target = null);

		let frame = null;

		track.addEventListener('scroll', () => {

			if(frame !== null) {
				return;
			}

			frame = requestAnimationFrame(() => {

				frame = null;

				if(target !== null && Math.abs(track.scrollLeft - (track.children[target].offsetLeft - track.children[0].offsetLeft)) < 1) {
					target = null;
				}

				this.update(carousel);

			});

		}, {passive: true});

		carousel.qsa(':scope > .util-carousel-dots > button', dot => dot.addEventListener('click', () => {

			const position = Array.from(dot.parentElement.children).indexOf(dot);

			// Le navigateur borne le défilement en fin de piste : le point d'une des dernières cartes d'un
			// carrousel qui en montre plusieurs les amène toutes.
			track.scrollTo({left: track.children[position].offsetLeft - track.children[0].offsetLeft});

		}));

		carousel.qsa(':scope > .util-carousel-nav > [data-carousel-step]', button => button.addEventListener('click', () => {

			const slides = track.children;
			const step = (slides.length > 1) ? slides[1].offsetLeft - slides[0].offsetLeft : track.clientWidth;
			const position = track.scrollLeft / step;
			const moving = (target !== null && position >= Math.min(origin, target) - 0.5 && position <= Math.max(origin, target) + 0.5);
			const from = moving ? target : Math.round(position);

			if(moving === false) {
				origin = from;
			}
			target = Math.min(Math.max(from + parseInt(button.dataset.carouselStep), 0), slides.length - 1);

			track.scrollTo({left: slides[target].offsetLeft - slides[0].offsetLeft});

		}));

		// Une piste qui change de largeur sans défiler : un pli qui s'ouvre, un palier franchi par la
		// fenêtre. Sans quoi un carrousel apparu dans un pli ouvert après coup n'aurait aucun point.
		new ResizeObserver(() => this.update(carousel)).observe(track);

		this.update(carousel);

	}

	/*
	 * Les points des diapositives affichées. Une piste sans largeur est hors de vue, dans un panneau
	 * replié : aucune diapositive n'y est affichée.
	 *
	 * Le pas se mesure d'une diapositive à la suivante, écart compris, et non à la largeur de la piste :
	 * `util-carousel-cards` en montre plusieurs à la fois. Le premier affichage pose d'abord la
	 * diapositive désignée, puis tout se mesure avant d'écrire.
	 */
	static update(carousel) {

		const track = carousel.qs(':scope > .util-carousel-track');
		const width = track.clientWidth;

		if(width === 0) {
			return;
		}

		// Une piste qui tient sans défiler montre toutes ses diapositives (`util-carousel-spread` au
		// large) : la diapositive désignée et celle qu'on regardait attendent qu'elle redevienne étroite,
		// sans quoi la première, seule à sa place de défilement, les remplacerait.
		const fits = (track.scrollWidth <= width);

		// Sans animation : la diapositive désignée est celle qu'on doit voir en arrivant, pas une
		// destination.
		if(carousel.carouselCurrent !== undefined && fits === false) {

			if(carousel.carouselCurrent !== null) {
				track.style.scrollBehavior = 'auto';
				track.scrollLeft = carousel.carouselCurrent.offsetLeft - track.children[0].offsetLeft;
				track.style.scrollBehavior = '';
			}

			delete carousel.carouselCurrent;

		}

		const slides = Array.from(track.children);
		const step = (slides.length > 1) ? slides[1].offsetLeft - slides[0].offsetLeft : width;
		const first = Math.round(track.scrollLeft / step);
		const visible = Math.max(1, Math.round(width / step));

		const dots = carousel.qs(':scope > .util-carousel-dots');

		if(dots !== null) {
			dots.hidden = fits;
			Array.from(dots.children).forEach((dot, index) => dot.classList.toggle('selected', index >= first && index < first + visible));
		}

		const nav = carousel.qs(':scope > .util-carousel-nav');

		if(nav !== null) {

			const label = slides[Math.min(first, slides.length - 1)].dataset.carouselLabel;

			if(carousel.dataset.carouselKey !== undefined && fits === false) {
				this.labels.set(carousel.dataset.carouselKey, label);
			}

			nav.qs('.util-carousel-label').textContent = label;
			nav.qs('[data-carousel-step="-1"]').disabled = (first === 0);
			nav.qs('[data-carousel-step="1"]').disabled = (first + visible >= slides.length);
		}

	}

}
