/**
 * Des rangées d'une scène qui défilent de côté sans barre, qui les grandirait dès qu'elles débordent : chacune s'estompe du côté
 * où il en reste, la molette d'une souris la fait défiler de côté, et une flèche se pose sur son bord, dans l'estompe
 * (scene.css, `.scene-scroll`) : sous un pointeur fin seulement, ou à tout pointeur dans une scène qui se tient au doigt
 * (`.scene-scroll-touch` sur le cadre). Les flèches désignent leur rangée par son nom dans `rows` (`data-scene-scroll`), disent
 * leur sens (`data-direction`, -1 ou 1) et partagent son parent positionné.
 *
 * `gutter` retire de son bord droit la rangée que la flèche avant couvrirait (`shade()`), et la scène qui le demande donne la
 * largeur du retrait à `.scene-scroll-gutter`, celle de ses flèches.
 *
 * Un script classique, posé par la scène qui s'en sert (`Asset::js('scene', 'scroll.js')`) : il ne lit rien de three.
 */
class SceneScroll {

	constructor(rows, arrows, { gutter = false } = {}) {

		this.rows = rows;
		this.arrows = arrows;
		this.gutter = gutter;

		this.observer = new ResizeObserver(() => this.shade());

		// Les rangées et les flèches survivent à la scène qui se ferme sur une erreur : dispose() leur retire ce qui la retiendrait
		this.listeners = new AbortController();
		const signal = this.listeners.signal;

		for(const row of Object.values(this.rows)) {
			row.addEventListener('scroll', () => this.shade(), { passive: true, signal });
			row.addEventListener('wheel', event => SceneScroll.wheel(row, event), { passive: false, signal });
			this.observer.observe(row);
		}

		// Une flèche avance d'un peu moins que la largeur montrée : l'entrée coupée au bord reste en vue, de l'autre côté
		for(const arrow of this.arrows) {
			arrow.addEventListener('click', () => {
				const row = this.rows[arrow.dataset.sceneScroll];
				// Sans animation pour qui l'a coupée dans son système : la rangée saute à sa place
				const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
				row.scrollBy({ left: Number(arrow.dataset.direction) * row.clientWidth * 0.8, behavior });
			}, { signal });
		}

	}

	/**
	 * Une rangée qui déborde s'estompe du côté où il en reste. Ses flèches se posent sur ses bords, de ce même côté, tant qu'elle se
	 * voit : une rangée peut rester en place, invisible. Une rangée de vignettes les centre sur leurs images, sous lesquelles vient
	 * le libellé, qu'une flèche ne doit jamais couvrir ; une autre, au milieu de sa hauteur.
	 *
	 * Avec `gutter`, une rangée sans image n'a que des libellés, et une rangée qui nomme ses groupes (`h5`) les tient à hauteur des
	 * images : l'une et l'autre se retirent de leur bord droit tant qu'elles débordent, et la flèche avant se pose dans la place
	 * laissée. Le retrait ne dépend que du débordement, jamais de la place défilée : posé ou retiré au premier pixel ou au bout, il
	 * changerait la largeur de la rangée sous le doigt qui la glisse, et la ferait sauter à contre-sens. Le bord gauche ne se retire
	 * jamais : au repos, il décalerait la rangée de ses voisines, et défilée, il la ferait sauter ; la flèche arrière se pose sur
	 * l'estompe, comme sur une rangée de vignettes. Le retrait ne tombe qu'avec le débordement, qu'il ne fait que creuser : il ne bat
	 * pas d'un tour à l'autre.
	 *
	 * Toutes les rangées se mesurent, puis toutes s'écrivent ; une rangée retirée change de taille et revient ici par l'observateur,
	 * ses flèches avec.
	 */
	shade() {

		const rows = Object.fromEntries(Object.entries(this.rows).map(([name, row]) => {

			const image = [...row.querySelectorAll('img')].find(img => img.offsetParent !== null);
			const named = [...row.querySelectorAll('h5')].some(heading => heading.offsetParent !== null);
			const middle = (image === undefined) ? row.offsetHeight / 2 : image.getBoundingClientRect().top - row.getBoundingClientRect().top + image.offsetHeight / 2;
			const style = getComputedStyle(row);

			return [name, {
				row,
				left: row.scrollLeft > 1,
				right: row.scrollLeft + row.clientWidth < row.scrollWidth - 1,
				gutter: (this.gutter && (image === undefined || named) && row.scrollWidth > row.clientWidth + 1),
				shown: (row.offsetParent !== null && style.visibility === 'visible'),
				top: row.offsetTop + middle,
				start: row.offsetLeft - parseFloat(style.marginLeft),
				end: row.offsetLeft + row.offsetWidth + parseFloat(style.marginRight)
			}];

		}));

		for(const { row, left, right, gutter } of Object.values(rows)) {
			row.classList.toggle('scene-more-left', left);
			row.classList.toggle('scene-more-right', right);
			row.classList.toggle('scene-scroll-gutter', gutter);
		}

		for(const arrow of this.arrows) {

			const { left, right, shown, top, start, end } = rows[arrow.dataset.sceneScroll];
			const forward = (arrow.dataset.direction === '1');

			arrow.classList.toggle('hide', shown === false || (forward ? right : left) === false);
			arrow.style.top = top +'px';
			arrow.style.left = (forward ? end : start) +'px';

		}

	}

	dispose() {
		this.observer.disconnect();
		this.listeners.abort();
	}

	/**
	 * La molette d'une souris ne tourne que de haut en bas : sur une rangée qui déborde, elle la fait défiler de côté. Au bout de la
	 * rangée, elle rend la main à la page. Un pavé tactile qui défile déjà de côté garde son geste.
	 */
	static wheel(row, event) {

		if(Math.abs(event.deltaY) <= Math.abs(event.deltaX)) {
			return;
		}

		// deltaY se compte en pixels, en lignes ou en pages selon la souris
		const delta = event.deltaY * [1, 16, row.clientWidth][event.deltaMode];
		const end = row.scrollWidth - row.clientWidth;

		if((delta < 0 && row.scrollLeft <= 0) || (delta > 0 && row.scrollLeft >= end - 1)) {
			return;
		}

		event.preventDefault();
		row.scrollLeft += delta;

	}

}
