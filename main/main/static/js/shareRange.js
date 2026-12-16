/*
 * Le geste de `util-share-range-track` : le range redessine les deux parts de la piste à chaque déplacement, et les
 * pour cent de `util-share-range-percents` quand la piste en porte.
 *
 * Le délégué est posé sur `document` : il vaut pour toute piste présente ou à venir, y compris dans un panneau
 * ouvert après coup. Au réveil d'une page, le navigateur peut rendre au range la valeur qu'il avait avant (retour
 * arrière, formulaire restauré) sans lever d'input : chaque piste présente est alors redessinée sur sa valeur. Un
 * écran qui change la valeur lui-même passe par `set()`, qui ne lève pas d'événement : l'écran sait déjà ce qu'il
 * vient de changer.
 */
class MainShareRange {

	static set(range, value) {

		range.value = value;

		this.draw(range);

	}

	static draw(range) {

		const value = parseInt(range.value);
		const parts = range.closest('.util-share-range-track').qsa(':scope > .util-progress > .util-progress-part');

		parts[0].style.width = value + '%';
		parts[1].style.width = (100 - value) + '%';

		// Les pour cent écrits sous la piste, quand l'écran les a demandés : seul le nombre change, le texte autour reste
		// celui que le serveur a traduit
		const percents = range.closest('.util-share-range-track').nextElementSibling;

		if(percents !== null && percents.matches('.util-share-range-percents')) {
			percents.children[0].textContent = percents.children[0].textContent.replace(/\d+/, value);
			percents.children[1].textContent = percents.children[1].textContent.replace(/\d+/, 100 - value);
		}

	}

}

document.addEventListener('input', (e) => {

	if(e.target.matches('.util-share-range-track > input[type="range"]')) {
		MainShareRange.draw(e.target);
	}

});

document.addEventListener('navigation.wakeup', () => {

	document.qsa('.util-share-range-track > input[type="range"]', range => MainShareRange.draw(range));

});
