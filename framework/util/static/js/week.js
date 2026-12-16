/**
 * Un ensemble de semaines ISO, au format de FormUi::week() (« 2026-W05 »), et le geste qui le change dans le
 * calendrier de FormUi::weeks() : deux clics sur des semaines libres ajoutent la plage entre elles, un clic sur une
 * semaine retenue retire sa plage dans l'année affichée, un clic sur un mois ajoute ses semaines ou les retire quand il est entier.
 *
 * La classe ne lit ni n'écrit le document, elle reçoit des semaines et rend l'ensemble qui en résulte.
 * Les plages ne sont pas gardées, elles se lisent dans l'ensemble au fil des lundis : deux plages qui se touchent se
 * fondent d'elles-mêmes. Une semaine se retire au milieu d'une plage en retirant la plage, puis en redessinant ses
 * deux morceaux.
 */
class UtilWeekSet {

	// Un lundi, origine du rang des semaines
	static ORIGIN = Date.UTC(1970, 0, 5);
	static DAY = 86400000;

	constructor(weeks = []) {

		this.weeks = new Set();

		// La semaine posée par le premier clic, en attente du second
		this.pending = null;

		weeks.forEach(week => this.add(week));

	};

	// Le rang de la semaine compté depuis ORIGIN, ou null pour un texte qui n'est pas une semaine qui existe
	static getIndex(week) {

		const match = (typeof week === 'string') ? week.match(/^([0-9]{4})-W([0-9]{2})$/) : null;

		if(match === null) {
			return null;
		}

		const year = parseInt(match[1]);
		const number = parseInt(match[2]);

		// Le 4 janvier est toujours dans la semaine 1
		const january = Date.UTC(year, 0, 4);
		const monday = january - ((new Date(january).getUTCDay() + 6) % 7) * UtilWeekSet.DAY + (number - 1) * 7 * UtilWeekSet.DAY;

		const index = Math.round((monday - UtilWeekSet.ORIGIN) / (7 * UtilWeekSet.DAY));

		// La semaine 53 d'une année qui n'en a que 52, ou une semaine 00, retombe sur une autre semaine
		return (UtilWeekSet.getWeek(index) === week) ? index : null;

	};

	static getWeek(index) {

		const thursday = new Date(UtilWeekSet.ORIGIN + (index * 7 + 3) * UtilWeekSet.DAY);
		const year = thursday.getUTCFullYear();
		const number = 1 + Math.floor((thursday.getTime() - Date.UTC(year, 0, 1)) / (7 * UtilWeekSet.DAY));

		return year +'-W'+ String(number).padStart(2, '0');

	};

	// Les semaines de l'une à l'autre, bornes comprises, dans n'importe quel ordre et d'une année à l'autre
	static getSpan(from, to) {

		const fromIndex = UtilWeekSet.getIndex(from);
		const toIndex = UtilWeekSet.getIndex(to);

		if(fromIndex === null || toIndex === null) {
			return [];
		}

		const weeks = [];

		for(let index = Math.min(fromIndex, toIndex); index <= Math.max(fromIndex, toIndex); index++) {
			weeks.push(UtilWeekSet.getWeek(index));
		}

		return weeks;

	};

	has(week) {
		return this.weeks.has(week);
	};

	add(week) {

		if(UtilWeekSet.getIndex(week) !== null) {
			this.weeks.add(week);
		}

	};

	remove(week) {
		this.weeks.delete(week);
	};

	// Les semaines rangées dans le temps : le format AAAA-Wss se trie comme du texte
	getValues() {
		return [...this.weeks].sort();
	};

	getYears() {
		return [...new Set(this.getValues().map(week => week.substring(0, 4)))];
	};

	// Les plages, [première, dernière], chacune faite de semaines qui se suivent
	getRuns() {

		const runs = [];
		let last = null;

		this.getValues().forEach(week => {

			const index = UtilWeekSet.getIndex(week);

			if(last !== null && index === last + 1) {
				runs[runs.length - 1][1] = week;
			} else {
				runs.push([week, week]);
			}

			last = index;

		});

		return runs;

	};

	getRun(week) {
		return this.getRuns().find(([from, to]) => week >= from && week <= to) ?? null;
	};

	addSpan(from, to) {
		UtilWeekSet.getSpan(from, to).forEach(week => this.add(week));
	};

	removeSpan(from, to) {
		UtilWeekSet.getSpan(from, to).forEach(week => this.remove(week));
	};

	// La part de la plage de cette semaine qui tombe dans son année, la seule que montre le calendrier de cette année
	getYearRun(week) {

		const run = this.getRun(week);

		if(run === null) {
			return null;
		}

		const year = parseInt(week.substring(0, 4));
		const first = year +'-W01';
		const last = UtilWeekSet.getWeek(UtilWeekSet.getIndex((year + 1) +'-W01') - 1);

		return [(run[0] < first) ? first : run[0], (run[1] > last) ? last : run[1]];

	};

	// La plage de cette semaine retirée, dans son année seulement : on ne retire pas ce qu'on ne voit pas
	removeRun(week) {

		const run = this.getYearRun(week);

		if(run !== null) {
			this.removeSpan(run[0], run[1]);
		}

	};

	/**
	 * Le clic sur une semaine. Sans semaine en attente, une semaine retenue retire sa plage dans son année, une semaine
	 * libre devient l'attente ; avec une semaine en attente, la plage de l'une à l'autre est ajoutée. Rend ce que le clic
	 * a fait : 'removed', 'pending' ou 'added'.
	 */
	click(week) {

		if(UtilWeekSet.getIndex(week) === null) {
			return null;
		}

		if(this.pending !== null) {

			this.addSpan(this.pending, week);
			this.pending = null;

			return 'added';

		}

		if(this.has(week)) {

			this.removeRun(week);

			return 'removed';

		}

		this.pending = week;

		return 'pending';

	};

	// Échap annule le premier clic
	cancel() {

		const cancelled = (this.pending !== null);

		this.pending = null;

		return cancelled;

	};

	/**
	 * Ce que ferait un clic sur cette semaine, montré sous le pointeur : avec une semaine en attente, la plage qu'il
	 * ajouterait ; sans attente, la plage d'une semaine retenue dans son année, qu'il retirerait. isRemoval() dit lequel des deux.
	 */
	getPreview(week) {

		if(this.pending !== null) {
			return UtilWeekSet.getSpan(this.pending, week);
		}

		const run = this.getYearRun(week);

		return (run === null) ? [] : UtilWeekSet.getSpan(run[0], run[1]);

	};

	// Le clic sur cette semaine retirerait sa plage
	isRemoval(week) {
		return (this.pending === null && this.has(week));
	};

	isComplete(weeks) {
		return weeks.length > 0 && weeks.every(week => this.has(week));
	};

	// Le clic sur un mois, avec ses semaines ISO : il les ajoute, ou les retire quand elles sont toutes retenues
	toggleMonth(weeks) {

		this.pending = null;

		if(this.isComplete(weeks)) {
			weeks.forEach(week => this.remove(week));
			return 'removed';
		}

		weeks.forEach(week => this.add(week));

		return 'added';

	};

};
