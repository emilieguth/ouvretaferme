/*
 * Le sommaire d'une page de lecture longue, posé dans une colonne de côté (`util-layout-aside-side`) : ses
 * liens `a[data-target]` nomment chacun l'`id` d'une section de la page. Il marque `is-selected` la section
 * qu'on lit, celle qui croise une ligne de lecture posée sous la barre collée en haut. Ses liens font défiler
 * sans toucher à l'adresse ni recharger la page : une ancre seule partirait vers l'accueil par le
 * `<base href>` des pages, et la navigation ajax, que le lien écarte (`data-ajax-navigation="never"`),
 * referait la page entière pour la même adresse.
 *
 * Il sert l'article d'aide (`\learning\HelpArticleUi::getArticle()`) et les règles de la communauté.
 * Un seul sommaire vit par page : `start()` défait l'observateur du précédent, qu'une navigation ajax a
 * remplacé.
 */
class MainSummary {

	static observer = null;

	// La ligne de lecture, en part de la hauteur de l'écran depuis son haut.
	static LINE = 0.2;

	static start(side) {

		if(MainSummary.observer !== null) {
			MainSummary.observer.disconnect();
			MainSummary.observer = null;
		}

		const links = Array.from(side.qsa('a[data-target]'));
		const sections = links.map(link => document.getElementById(link.dataset.target)).filter(section => section !== null);
		const read = new Set();

		MainSummary.observer = new IntersectionObserver(entries => {

			entries.forEach(entry => entry.isIntersecting ? read.add(entry.target) : read.delete(entry.target));

			const current = sections.find(section => read.has(section)) ?? MainSummary.getAbove(sections);

			links.forEach(link => link.classList.toggle('is-selected', link.dataset.target === current?.id));

		}, {rootMargin: `-${MainSummary.LINE * 100}% 0px -${99 - MainSummary.LINE * 100}% 0px`});

		sections.forEach(section => MainSummary.observer.observe(section));

	}

	static go(event, link) {

		const section = document.getElementById(link.dataset.target);

		if(section === null) {
			return;
		}

		event.preventDefault();
		section.scrollIntoView({behavior: 'smooth', block: 'start'});

	}

	/**
	 * Aucune section ne croise la ligne : la dernière commencée au-dessus d'elle, la première en haut de page.
	 */
	static getAbove(sections) {

		const line = window.innerHeight * MainSummary.LINE;
		const index = sections.map(section => section.getBoundingClientRect()).findLastIndex(rect => rect.top <= line);

		return sections[Math.max(index, 0)] ?? null;

	}

}
