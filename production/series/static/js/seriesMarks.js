/*
 * Les semaines des étapes d'une frise, sous son axe : le numéro de semaine sous chaque repère d'étape ou de bout de
 * période, et entre deux repères un pointillé qui porte l'écart en semaines dès six. Deux numéros à moins de 26 px
 * l'un de l'autre se recouvrent : le second s'efface, son pointillé reste. Le plan de culture (Series.renderMarks())
 * et le formulaire d'une série (SeriesWrite.renderMarks()) l'appellent, chacun avec ses repères.
 *
 * render() n'écrit que : l'appelant a déjà lu les positions de ses repères, en une passe, avant de l'appeler. Les
 * repères arrivent en { ts, x, label } : ts l'instant du repère en secondes, dont seul compte l'écart à son voisin,
 * x sa position en pixels depuis le bord gauche de la frise, label le texte de son numéro. Les positions s'écrivent
 * en fraction de la largeur : les numéros suivent la frise quand elle change de largeur, le temps que l'appelant les
 * rende de nouveau.
 */
class SeriesMarks {
	static prefix = 'series-marks';

	// La place en pixels qu'il faut entre deux repères pour y écrire leur écart, numéros compris. Elle et l'écart de 26 px
	// entre deux numéros suivent la taille des semaines (series.css)
	static room = 74;

	static render(layer, width, points, delayText) {

		const prefix = this.prefix;
		const at = x => (x / width * 100) +'%';

		points = [...points].sort((a, b) => a.ts - b.ts);

		// Deux repères sur la même semaine n'en font qu'un
		const unique = points.filter((point, i) => i === 0 || Math.abs(point.ts - points[i - 1].ts) > 86400);

		let h = '';

		unique.forEach((point, i) => {

			if(i === 0) {
				return;
			}

			const previous = unique[i - 1];
			const weeks = Math.round((point.ts - previous.ts) / 604800);

			// L'écart s'écrit dès six semaines, et s'il tient entre les deux numéros qui l'encadrent : au téléphone, six
			// semaines font moins que « 13 sem. » et deux demi-numéros
			const room = (point.x - previous.x >= this.room);

			h += '<div class="'+ prefix +'-delay" style="left: '+ at(previous.x) +'; width: '+ at(point.x - previous.x) +'">';
				h += (weeks >= 6 && room) ? '<span>'+ delayText(weeks) +'</span>' : '';
			h += '</div>';

		});

		let lastX = -Infinity;

		unique.forEach(point => {

			if(point.x - lastX < 26) {
				return;
			}

			lastX = point.x;
			h += '<span class="'+ prefix +'-mark" style="left: '+ at(point.x) +'">'+ point.label +'</span>';

		});

		layer.innerHTML = h;

	}

}
