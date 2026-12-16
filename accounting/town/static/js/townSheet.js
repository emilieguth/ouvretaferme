// Les fiches du bourg. Seul `TownScene` construit `TownSheet`, au montage : aucune classe n'y est lue au chargement, l'ordre
// des scripts ne lui importe pas.

/**
 * La fiche de chaque clé que la scène sait ouvrir, comme celles de la maquette du bourg (`donnees.js`, `ficheDe()`) : un
 * titre, un sous-titre, des blocs de rangs, une note et des sections de comptes. Une fiche est celle de l'exercice entier
 * ou d'un mois que sa clé nomme, jamais du mois que la lecture montre : elle ne change pas pendant qu'elle est ouverte.
 *
 * Elle lit la charge et ses lecteurs, et ses mots dans les textes de la page (`TownUi::getSheetTexts()`) : aucune phrase ne
 * s'écrit ici, la scène ne lui est pas passée.
 */
class TownSheet {

	// Les comptes qu'une section montre avant de replier les suivants, comme à la maquette (`VISIBLES`)
	static VISIBLE = 8;

	// Un montant sous 50 centimes ne fait pas un rang d'une liste de comptes ni d'une liste de lieux
	static LEAST = .5;

	// Les racines dont la fiche annuelle d'un lieu dit le solde au premier et au dernier jour, et ce qui le fait passer de
	// l'un à l'autre. Celles des associés et de la banque se disent en dette, comme leur étiquette (`TownScene.readDebt()`).
	// La banque a sa fiche à elle (`getBank()`)
	static ROOTS = { associates: ['455', '101'], staff: ['421'], state: ['13'] };
	static DEBTS = { '455': 'associates', '16': 'bank' };

	// Les racines dont la fiche dit mois par mois ce qui s'y écrit sans argent. Les salaires passés au 421 en feraient un
	// rang par paie : la fiche les dit en un seul
	static MONTHLY = ['455', '101', '13'];

	// Les comptes de résultat que la fiche annuelle d'un lieu détaille, par leurs racines. Les salaires disent le leur
	// dans leur note
	static RESULTS = { customers: ['70'], suppliers: ['60', '61', '62'] };

	// Les racines qui ont leur convoi (`TownConvoys`) et la fiche qu'il ouvre
	static CONVOYS = ['68', '747'];

	// Ce que la fiche de l'État nomme, par les racines de ses comptes de contrepartie, comme à la maquette : la TVA qu'il
	// rembourse, les subventions qu'il verse et la TVA qu'on lui verse. Le reste, ce sont les taxes réglées
	static STATE = { refunds: ['44583'], grants: ['74', '13'], vat: ['4455'] };

	// Le capital des associés, que leur fiche sépare de ce qui leur est dû
	static CAPITAL = '101';

	// La racine des comptes de stock, dont le tas devant le hangar dit le solde, et celle de la production stockée
	static STOCK = '3';
	static STORED = '71';

	// La racine des salaires, dont les rémunérations des associés du dernier jour font partie
	static STAFF = '64';
	static ASSOCIATE = '455';

	/**
	 * `format` et `signed` écrivent un montant à l'euro, sans signe et avec son signe. Les lecteurs sont ceux de la scène,
	 * construits sur la même charge.
	 */
	constructor({ payload, texts, format, signed, treasury, flows, result, purchases, sales }) {

		this.payload = payload;
		this.texts = texts;
		this.words = texts.sheet;
		this.format = format;
		this.signed = signed;
		this.cents = TownScene.getFormat({ minimumFractionDigits: 2, maximumFractionDigits: 2 });
		this.signedCents = TownScene.getFormat({ signDisplay: 'exceptZero', minimumFractionDigits: 2, maximumFractionDigits: 2 });

		this.treasury = treasury;
		this.flows = flows;
		this.result = result;
		this.purchases = purchases;
		this.sales = sales;

		this.months = treasury.months;
		this.last = this.months - 1;

		this.sheets = new Map();

	}

	has(key) {
		return this.get(key) !== null;
	}

	/**
	 * La fiche de `key`, `{ title, subtitle, blocks, note, sections }`, ou null quand la clé n'en a pas. Un bloc est
	 * `{ title, rows }`, un rang `{ label, value, negative }`, une section `{ title, items, signed, counts }` et un compte
	 * `{ account, label, amount }`, où `account` est null pour ce qui n'est pas un compte, ou porte le numéro d'une classe.
	 * `counts` nomme ce que la section compte, dans son repli et dans son pied (`more` et `count`).
	 */
	get(key) {

		if(typeof key !== 'string') {
			return null;
		}

		if(this.sheets.has(key) === false) {
			this.sheets.set(key, this.build(key));
		}

		return this.sheets.get(key);

	}

	build(key) {

		const [type, ...parts] = key.split(':');
		const month = this.getMonth(parts.at(-1));

		switch(type) {

			case TownScene.PIG :
				return this.getPig();

			case TownScene.YEAR :
				return this.getYear();

			case TownScene.LOWEST :
				return this.getLowest();

			case TownScene.PRESIDENT :
				return this.getPresident();

			case TownScene.TRAILER :
				return this.getTrailer();

			case TownScene.TREASURY :
				return (month === null) ? null : this.getTreasuryMonth(month);

			case TownScene.PLACE_MONTH :
				return (month === null || parts.length !== 2 || this.flows.has(parts[0]) === false) ? null : this.getPlaceMonth(parts[0], month);

			case TownScene.INCOME :
			case TownScene.EXPENSE :
				return (month === null) ? null : this.getPosts(type, month);

			case TownScene.RESULT :
				return (month === null) ? null : this.getResult(month);

			case TownScene.QUAY :
				return this.getQuay();

			case TownScene.STALL :
				return (this.sales.has() && TownSales.SETS.includes(parts[0])) ? this.getStall(parts[0]) : null;

			case TownScene.CONVOY :
				return TownSheet.CONVOYS.includes(parts[0]) ? this.getConvoy(parts[0]) : null;

			case TownStock.KEY :
				return Object.hasOwn(this.flows.balances, TownSheet.STOCK) ? this.getStock() : null;

		}

		if(TownClosingCard.getClass(key) !== null) {
			return this.getClosing(TownClosingCard.getClass(key));
		}

		if(TownQuay.getFamily(key) !== null) {
			return this.purchases.families.includes(TownQuay.getFamily(key)) ? this.getFamily(TownQuay.getFamily(key)) : null;
		}

		if(TownStall.getPile(key) !== null) {
			return this.getPile(...TownStall.getPile(key));
		}

		// Un lieu bâti a sa fiche même quand rien ne l'a traversé, comme à la maquette : l'État d'une structure qui ne lui a
		// rien versé se lit à zéro. La banque et la malle ne se bâtissent qu'avec leurs flux
		if(Object.hasOwn(TownScene.PLACES, key) && (this.flows.has(key) || TownPlaces.OPTIONAL.includes(key) === false)) {
			return this.getPlace(key);
		}

		return null;

	}

	// Le rang d'un mois de l'exercice dans une clé, ou null
	getMonth(text) {

		const month = Number(text);

		return (text !== '' && Number.isInteger(month) && month >= 0 && month < this.months) ? month : null;

	}

	static sum(values) {
		return values.reduce((total, value) => total + value, 0);
	}

	// Les comptes de `accounts` dont le numéro commence par l'une des racines `roots`
	static pick(accounts, roots) {
		return accounts.filter(({ account }) => roots.some(root => account.startsWith(root)));
	}

	// Ce que les comptes `accounts` ont apporté à la trésorerie chaque mois, moins ce qu'ils en ont reçu
	getNets(accounts) {
		return Array.from({ length: this.months }, (_, month) => TownSheet.sum(accounts.map(({ in: accountIn, out: accountOut }) => accountIn[month] - accountOut[month])));
	}

	/**
	 * Les mois où la série `series` porte un montant, « en mars » ou « de janvier à mai », comme à la maquette (`periode`,
	 * `donnees.js`). Seul un rang dont le total ne s'arrondit pas à zéro au centime la demande : l'un de ses mois en porte.
	 */
	getPeriod(series) {

		const periods = this.words.periods;
		const months = series.flatMap((amount, month) => TownSheet.isCent(amount) ? [month] : []);

		return (months.length === 1) ? periods.one[months[0]] : periods.span.replace('{from}', periods.from[months[0]]).replace('{to}', periods.to[months.at(-1)]);

	}

	// Le rang d'une série sur l'exercice, nommé par sa période à la place de `{value}` dans `label`
	periodRow(label, series) {
		return this.row(label.replace('{value}', this.getPeriod(series)), TownSheet.sum(series));
	}

	/**
	 * Un rang, son montant écrit sans signe ou avec (`signed`), à l'euro ou, `digits` à 2, avec ses centimes, et en rouge
	 * s'il est négatif une fois arrondi ainsi. `amount` garde le montant au centime, que les rangs d'un solde refont
	 * (`getMoves()`).
	 */
	row(label, value, signed = false, digits = 0) {
		return { label, value: this.write(value, signed, digits), negative: TownSheet.round(value, digits) < 0, amount: value, digits };
	}

	// Un montant écrit à l'euro, ou avec ses centimes quand `digits` vaut 2, avec son signe si `signed`
	write(value, signed = false, digits = 0) {

		const format = (digits === 0) ? (signed ? this.signed : this.format) : (signed ? this.signedCents : this.cents);

		return format.format(TownSheet.round(value, digits));

	}

	// Un montant arrondi à `digits` décimales, sans zéro négatif
	static round(value, digits) {
		return (Math.round(value * 10 ** digits) / 10 ** digits) || 0;
	}

	signedRow(label, value, digits = 0) {
		return this.row(label, value, true, digits);
	}

	// Les décimales d'un montant qui ne doit pas s'écrire « 0 € » : ses centimes sous un euro, aucune au-delà. Le seuil se
	// lit au centime, une différence de deux montants au centime pouvant tomber à 0,99999… pour un euro exact.
	static getDigits(amount) {
		return (Math.abs(Math.round(amount * 100)) < 100) ? 2 : 0;
	}

	// Un rang dont la valeur est déjà écrite
	textRow(label, value, amount = null) {
		return { label, value, negative: false, amount };
	}

	/**
	 * Le solde de la racine `root` en dette, dans le sens de l'étiquette de son lieu : « dû » quand la structure doit, sinon
	 * ce que les associés ou la banque lui doivent.
	 */
	debtRow(label, root, owed) {

		const texts = this.texts[TownSheet.DEBTS[root]];
		const amount = Math.round(owed) || 0;

		return this.textRow(label, ((amount >= 0) ? texts.owed : texts.owing).replace('{value}', this.format.format(Math.abs(amount))), owed);

	}

	// Le solde de la racine `root` à la fin du mois `month`, au premier jour pour -1 : celui du dernier mois compte les
	// écritures du dernier jour, comme l'étiquette du lieu une fois la clôture jouée
	getBalance(root, month) {

		const { opening, lastDay, nets } = this.flows.balances[root];

		if(month < 0) {
			return opening;
		}

		return opening + nets[month] + ((month === this.last) ? lastDay : 0);

	}

	/**
	 * Les comptes d'une section, les plus gros d'abord, sans ceux qui restent sous `LEAST`. `counts` compte des comptes,
	 * sauf pour une section qui liste autre chose, comme des classes.
	 */
	section(title, items, signed = false, counts = this.words) {

		return {
			title,
			items: items.filter(({ amount }) => Math.abs(amount) >= TownSheet.LEAST).sort((item1, item2) => Math.abs(item2.amount) - Math.abs(item1.amount)),
			signed,
			counts: { more: counts.more, count: counts.count }
		};

	}

	// Les comptes de résultat dont le numéro commence par l'une des racines `roots`, sur un mois ou sur l'exercice (`month`
	// null)
	getResultAccounts(roots, month) {

		return this.payload.result.accounts
			.filter(({ account }) => roots.some(root => account.startsWith(root)))
			.map(({ account, label, months }) => ({ account, label, amount: (month === null) ? TownSheet.sum(months) : months[month] }));

	}

	getPig() {

		const words = this.words;
		const { opening, in: entries, out: exits, balance, lowest, accounts } = this.payload.treasury;

		return {
			title: words.pig.title,
			subtitle: null,
			blocks: [
				{ title: words.from, rows: [this.row(words.start, opening), this.row(words.pig.entries, TownSheet.sum(entries))] },
				{ title: words.to, rows: [this.row(words.pig.exits, TownSheet.sum(exits)), this.row(words.end, balance[this.last])] }
			],
			note: words.pig.lowest.replace('{value}', this.format.format(Math.round(lowest.balance) || 0)),
			sections: [this.section(words.pig.accounts, accounts.map(({ account, label, months }) => ({ account, label, amount: months[this.last] })))]
		};

	}

	getTreasuryMonth(month) {

		const words = this.words;
		const { in: entries, out: exits, balance, accounts } = this.payload.treasury;

		// Ce que chaque lieu a fait entrer ou sortir dans le mois, vu de la trésorerie : les plus gros apports d'abord
		const places = Object.entries(this.flows.places)
			.map(([place, { entries: placeEntries, exits: placeExits }]) => [place, placeEntries[month] - placeExits[month]])
			.filter(([, net]) => Math.abs(net) >= TownSheet.LEAST)
			.sort(([, net1], [, net2]) => net2 - net1);

		return {
			title: words.titles.treasury[month],
			subtitle: null,
			blocks: [
				{ title: words.month, rows: [this.row(words.monthStart, this.treasury.start(month)), this.signedRow(words.in, entries[month]), this.signedRow(words.out, -exits[month]), this.row(words.after, balance[month])] },
				{ title: words.with, rows: places.map(([place, net]) => this.signedRow(this.texts.places[place], net)) }
			],
			note: null,
			sections: [this.section(words.pig.monthAccounts, accounts.map(({ account, label, months }) => ({ account, label, amount: months[month] })))]
		};

	}

	/**
	 * Un lieu sur l'exercice : ce qui en est venu et ce qui y est parti, le solde de ses racines au premier et au dernier
	 * jour avec ce qui l'a fait passer de l'un à l'autre, puis ses comptes de contrepartie et, pour les ventes et les
	 * charges, ce que le résultat en dit, comme à la maquette (`FICHES`, `donnees.js`). Les charges disent ce que leur
	 * montant compte et ce qu'il ne compte pas, les investissements ce qui s'use, les salaires ce que l'exercice en compte,
	 * et la banque son emprunt et ses intérêts (`getBank()`).
	 */
	getPlace(place) {

		const words = this.words;
		const { entries, exits, accounts } = this.getFlows(place);
		const entered = TownSheet.sum(entries);
		const exited = TownSheet.sum(exits);

		if(place === TownPlaces.BANK && Object.hasOwn(this.flows.balances, TownScene.LOAN)) {
			return this.getBank(accounts);
		}

		const blocks = this.getExchanges(place, accounts, entered, exited);

		const roots = (TownSheet.ROOTS[place] ?? []).filter(root => Object.hasOwn(this.flows.balances, root));

		for(const root of roots) {

			const opening = this.getBalance(root, -1);
			const closing = this.getBalance(root, this.last);
			const moves = this.getMoves(root);

			// Une subvention à amortir n'a sa ligne que si l'exercice en porte une
			if(Math.round(opening) === 0 && Math.round(closing) === 0 && moves.length === 0 && Object.hasOwn(TownSheet.DEBTS, root) === false) {
				continue;
			}

			const write = (label, value) => Object.hasOwn(TownSheet.DEBTS, root) ? this.debtRow(label, root, value) : this.row(label, value);

			blocks.push({ title: words.places.debts[root], rows: [write(words.start, opening), ...moves, write(words.end, closing)] });

		}

		const notes = [];

		// Les fiches d'immobilisation ne sont dans la charge que pour qui a le droit de lire leur registre
		const assets = (place === TownPlaces.INVESTMENTS && this.payload.assets !== undefined);

		if(assets) {
			notes.push(this.texts.sheet.assets.note);
		}

		if(place === TownPlaces.INVESTMENTS && Object.hasOwn(this.flows.balances, '68')) {

			const wear = this.getOutside('68');

			if(wear.length > 0) {
				blocks.push({ title: words.places.wear.title, rows: wear.map(([month, amount]) => this.signedRow(words.places.wear.row.replace('{value}', month), amount)) });
				notes.push(words.places.wear.note.replace('{value}', this.format.format(Math.round(-TownSheet.sum(wear.map(([, amount]) => amount))) || 0)));
			}

		}

		if(place === TownPlaces.STAFF) {
			notes.push(...this.getStaffNotes(roots.includes('421')));
		}

		const sections = [this.section(words.byAccount, accounts.map(({ account, label, in: accountIn, out: accountOut }) => ({ account, label, amount: TownSheet.sum(accountIn) - TownSheet.sum(accountOut) })), true)];

		const remunerations = this.getRemunerations();

		if(place === TownPlaces.ASSOCIATES) {

			blocks.push(...this.getCapital(accounts));

			if(remunerations !== null) {
				notes.push(words.remunerations.associatesNote.replace('{value}', this.format.format(Math.round(remunerations.amount))));
				sections.push(this.section(words.remunerations.associates, this.getRemunerated(remunerations)));
			}

		}

		if(Object.hasOwn(TownSheet.RESULTS, place)) {
			sections.push(this.section(words.places.results[place], this.getResultAccounts(TownSheet.RESULTS[place], null)));
		}

		if(assets) {
			sections.push(this.section(this.texts.sheet.assets.title, TownSheet.getByLabel(this.payload.assets).map(({ label, value }) => ({ account: null, label, amount: value }))));
		}

		const subtitle = (place === TownPlaces.STATE) ? this.getStateSubtitle(accounts) : (words.places.subtitles[place] ?? null);

		return {
			title: this.texts.places[place],
			subtitle: (subtitle === null) ? null : subtitle.replace('{value}', this.format.format(Math.round(exited - entered) || 0)),
			blocks,
			note: (notes.length === 0) ? null : notes.join(' '),
			sections
		};

	}

	/**
	 * Les immobilisations `assets` additionnées par libellé, dans l'ordre où chacun paraît. La charge nomme une fiche par le
	 * compte du plan qui la porte, jamais par sa désignation (`TownLib::getAssets()`) : deux fiches du même compte ne se
	 * distinguent pas, et la fiche compte des comptes.
	 */
	static getByLabel(assets) {

		const values = new Map();

		assets.forEach(({ label, value }) => values.set(label, (values.get(label) ?? 0) + value));

		return [...values].map(([label, value]) => ({ label, value }));

	}

	/**
	 * Les flux du lieu `place`, à zéro pour un lieu bâti que rien n'a traversé : la charge ne porte que les lieux qui ont vu
	 * passer un euro (`TownFlows.has()`).
	 */
	getFlows(place) {

		if(this.flows.has(place)) {
			return this.flows.places[place];
		}

		const zeros = new Array(this.months).fill(0);

		return { entries: zeros, exits: zeros, accounts: [] };

	}

	/**
	 * Ce qui est venu du lieu `place` et ce qui y est parti, les deux premiers blocs de sa fiche : les charges disent ce que
	 * leur montant compte, les associés et l'État nomment leurs mouvements, comme à la maquette.
	 */
	getExchanges(place, accounts, entered, exited) {

		const words = this.words;

		switch(place) {

			case TownPurchases.PLACE :
				return this.getSettled(exited - entered);

			case TownPlaces.ASSOCIATES :
				return this.getContributions(accounts);

			case TownPlaces.STATE :
				return this.getState(accounts);

		}

		return [
			{ title: words.from, rows: [this.row(words.places.entered, entered)] },
			{ title: words.to, rows: [this.row(words.places.exited, exited)] }
		];

	}

	/**
	 * Ce que les associés ont apporté et ce qu'on leur a rendu, chacun par sa période : le net de chaque mois de leurs
	 * comptes hors capital, et une baisse du capital compte parmi ce qu'on leur rend.
	 */
	getContributions(accounts) {

		const words = this.words;
		const texts = words.places.associates;

		const capital = this.getNets(TownSheet.pick(accounts, [TownSheet.CAPITAL]));
		const current = this.getNets(accounts.filter(({ account }) => account.startsWith(TownSheet.CAPITAL) === false));

		const write = (label, none, series) => TownSheet.isCent(TownSheet.sum(series)) ? this.periodRow(label, series) : this.textRow(none, texts.none);

		return [
			{ title: words.from, rows: [write(texts.contributions, texts.contributionsNone, current.map(net => Math.max(0, net)))] },
			{ title: words.to, rows: [write(texts.refunds, texts.refundsNone, current.map((net, month) => Math.max(0, -net) + Math.max(0, -capital[month])))] }
		];

	}

	// Le capital que la trésorerie a apporté, par sa période, quand elle en a apporté
	getCapital(accounts) {

		const texts = this.words.places.associates;
		const contributions = this.getNets(TownSheet.pick(accounts, [TownSheet.CAPITAL])).map(net => Math.max(0, net));

		return TownSheet.isCent(TownSheet.sum(contributions)) ? [{ title: texts.capital, rows: [this.periodRow(texts.contributions, contributions)] }] : [];

	}

	/**
	 * Ce que l'État a rendu et versé, puis ce qui lui a été réglé : la TVA versée dit « aucune » quand la structure n'en a
	 * pas versé, et les taxes n'ont leur rang que si elles portent un montant. Les rangs refont ce qui est entré et sorti.
	 */
	getState(accounts) {

		const words = this.words;
		const texts = words.places.state;
		const { refunds: refundRoots, grants: grantRoots, vat: vatRoots } = TownSheet.STATE;

		const refunds = this.getNets(TownSheet.pick(accounts, refundRoots));
		const grants = this.getNets(TownSheet.pick(accounts, grantRoots));
		const taxes = this.getNets(accounts.filter(({ account }) => [...refundRoots, ...grantRoots, ...vatRoots].some(root => account.startsWith(root)) === false)).map(net => -net);

		const from = [this.row(texts.grants, TownSheet.sum(grants))];
		const to = [this.isVatPaid(accounts) ? this.row(texts.vat, -TownSheet.sum(this.getNets(TownSheet.pick(accounts, vatRoots)))) : this.textRow(texts.vat, texts.vatNone)];

		if(TownSheet.isCent(TownSheet.sum(refunds))) {
			from.unshift(this.periodRow(texts.vatRefund, refunds));
		}

		if(TownSheet.isCent(TownSheet.sum(taxes))) {
			to.unshift(this.periodRow(texts.taxes, taxes));
		}

		return [{ title: words.from, rows: from }, { title: words.to, rows: to }];

	}

	// Une TVA versée à l'État, comme à la maquette (`tvaPayee`) : un compte 4455 qui porte un montant
	isVatPaid(accounts) {
		return TownSheet.pick(accounts, TownSheet.STATE.vat).some(({ in: accountIn, out: accountOut }) => Math.abs(TownSheet.sum(accountIn) - TownSheet.sum(accountOut)) >= TownSheet.LEAST);
	}

	/**
	 * Le sous-titre de l'État : la structure est en crédit de TVA quand elle n'en a pas versé et qu'on lui en a remboursé.
	 * La maquette le pose sans le remboursement, et le dirait d'une structure qui n'a rien à voir avec la TVA.
	 */
	getStateSubtitle(accounts) {
		return (this.isVatPaid(accounts) === false && TownSheet.isCent(TownSheet.sum(this.getNets(TownSheet.pick(accounts, TownSheet.STATE.refunds))))) ? this.words.places.state.credit : null;
	}

	/**
	 * Les comptes courants que les rémunérations font monter, chacun pour son net, crédit moins débit : leur somme est
	 * le montant des rémunérations, ce que le dernier jour ajoute au dû des associés.
	 */
	getRemunerated({ debited, credited }) {

		const debit = account => TownSheet.sum(debited.filter(item => item.account === account).map(({ amount }) => amount));

		return TownSheet.pick(credited, [TownSheet.ASSOCIATE]).map(item => ({ ...item, amount: item.amount - debit(item.account) }));

	}

	/**
	 * Les rémunérations des associés inscrites le dernier jour d'un exercice clos à leurs comptes courants
	 * (`TownLib::getRemunerations()`), ou null quand l'exercice n'en porte pas.
	 */
	getRemunerations() {
		return (this.payload.closing !== undefined && this.payload.result.remunerations.amount >= TownSheet.LEAST) ? this.payload.result.remunerations : null;
	}

	/**
	 * La part des rémunérations dans les salaires du dernier jour : `remunerated` est leur net au 455, la mesure de la note
	 * des salaires, `rest` ce que la classe compte d'autre ce jour-là, les cotisations de leurs pièces ou une paie au 421
	 * par exemple, et `whole` dit qu'il n'y a pas de reste au centime. La classe ne prend le nom des rémunérations que dans
	 * ce cas, sur sa fiche comme sur la carte du dernier jour (décidé le 2026-10-27). Null sans rémunérations.
	 */
	getStaffShare() {

		const remunerations = this.getRemunerations();

		if(remunerations === null) {
			return null;
		}

		const lastDay = -(this.result.getLastDay().find(({ class: number }) => number === TownSheet.STAFF)?.effect ?? 0);
		const remunerated = remunerations.amount;

		return { remunerated, rest: lastDay - remunerated, whole: TownSheet.isCent(lastDay - remunerated) === false };

	}

	// Le nom de chaque classe sur la carte du dernier jour, où les salaires prennent celui des rémunérations quand elles font
	// toute la classe, comme sur leur fiche
	getClosingClasses() {
		return (this.getStaffShare()?.whole === true) ? { ...this.texts.result.classes, [TownSheet.STAFF]: this.texts.result.remunerations } : this.texts.result.classes;
	}

	// Les comptes de la racine `root` dans tous les lieux, où que leur lieu les range, comme le solde de `TownFlows`
	getRootAccounts(root) {
		return Object.values(this.flows.places).flatMap(({ accounts }) => accounts).filter(({ account }) => account.startsWith(root));
	}

	/**
	 * Ce qui s'est écrit sans argent aux comptes de la racine `root`, `[mois, montant]` : un rang par mois qui en porte, au
	 * centime, et pour un exercice clos le dernier jour à part, joué à la clôture. Crédit moins débit, comme le solde.
	 */
	getOutside(root) {

		const { months, lastDay = 0 } = this.payload.balances[root];
		const outside = months.map((amount, month) => [this.texts.head.months[month], amount]);

		if(this.payload.closing !== undefined) {
			outside.push([this.words.closing.day, lastDay]);
		}

		return outside.filter(([, amount]) => TownSheet.isCent(amount));

	}

	// Un montant qui ne s'arrondit pas à zéro au centime : les rangs d'un solde n'en laissent aucun, ils le refont
	static isCent(amount) {
		return Math.round(amount * 100) !== 0;
	}

	/**
	 * Ce qui fait passer le solde de la racine `root` du premier jour au dernier, que ses rangs refont au centime : ce que
	 * ses comptes ont apporté à la trésorerie ou en ont reçu, puis ce qui s'y est écrit sans argent.
	 */
	getMoves(root) {

		const words = this.words.places;
		const rows = [];

		const cash = TownSheet.sum(this.getRootAccounts(root).map(({ in: accountIn, out: accountOut }) => TownSheet.sum(accountIn) - TownSheet.sum(accountOut)));

		if(TownSheet.isCent(cash)) {
			rows.push(this.signedRow(words.cash[root], cash));
		}

		const outside = this.getOutside(root);

		if(TownSheet.MONTHLY.includes(root)) {
			rows.push(...outside.map(([month, amount]) => this.signedRow(words.outside[root].replace('{value}', month), amount)));
		} else if(outside.length > 0) {
			rows.push(this.signedRow(words.outside[root], TownSheet.sum(outside.map(([, amount]) => amount))));
		}

		return rows;

	}

	/**
	 * Ce que le montant des charges compte, du hors taxes au réglé comme au quai, et ce qu'il ne compte pas : les salaires
	 * réglés et les charges de l'exercice.
	 */
	getSettled(settled) {

		const words = this.words;
		const { total, vat, other } = this.purchases.summary(this.last);
		const staff = this.flows.has(TownPlaces.STAFF) ? TownSheet.sum(this.flows.places[TownPlaces.STAFF].exits) - TownSheet.sum(this.flows.places[TownPlaces.STAFF].entries) : 0;

		return [
			{ title: words.places.settled.counts, rows: [this.row(words.quay.total, total), this.row(words.quay.vat, vat), this.row(words.quay.other, other), this.row(words.quay.sum, settled)] },
			{ title: words.places.settled.excludes, rows: [this.row(words.places.settled.staff, staff), this.row(words.places.results[TownPurchases.PLACE], TownSheet.sum(this.payload.result.expense))] }
		];

	}

	/**
	 * La note des salaires : ce que l'exercice en compte, puis ce qui en a été passé le dernier jour d'un exercice clos, et ce
	 * que devient un salaire passé sans être payé quand le 421 a son bloc.
	 */
	getStaffNotes(due) {

		const words = this.words.places.staff;
		const notes = [words.year.replace('{value}', this.format.format(Math.round(TownSheet.sum(this.getResultAccounts([TownSheet.STAFF], null).map(({ amount }) => amount))) || 0))];

		if(this.payload.closing !== undefined) {

			// Ce que le dernier jour passe aux salaires, dont les rémunérations inscrites aux comptes des associés ont leur
			// phrase, puis le reste, la part et le reste étant ceux de la fiche de clôture du 64 (`getStaffShare()`), au même
			// arrondi : une seule mesure
			const lastDay = -(this.result.getLastDay().find(({ class: number }) => number === TownSheet.STAFF)?.effect ?? 0);
			const share = this.getStaffShare();
			const rest = (share === null) ? lastDay : share.rest;

			if(share !== null) {
				notes.push(this.words.remunerations.staff.replace('{value}', this.format.format(Math.round(share.remunerated))));
			}

			if(TownSheet.isCent(rest)) {
				notes.push(words.lastDay.replace('{value}', this.write(rest, false, TownSheet.getDigits(rest))));
			}

		}

		if(due) {
			notes.push(words.due);
		}

		return notes;

	}

	/**
	 * La banque : l'emprunt qu'elle a versé, ce que la trésorerie lui a rendu et ce qui a baissé la dette sans elle, ce qui
	 * lui est dû au premier et au dernier jour, que ces rangs refont, puis les intérêts passés sans mouvement de la
	 * trésorerie, ce que le résultat compte aux comptes 66 moins ce que la trésorerie en a réglé.
	 */
	getBank(accounts) {

		const words = this.words;
		const texts = words.places.bank;
		const root = TownScene.LOAN;
		const kept = this.getRootAccounts(root);

		const borrowed = TownSheet.sum(kept.map(({ in: accountIn }) => TownSheet.sum(accountIn)));
		const repaid = TownSheet.sum(kept.map(({ out: accountOut }) => TownSheet.sum(accountOut)));
		const outside = this.getOutside(root).map(([month, amount]) => this.signedRow(texts.outside.replace('{value}', month), amount));

		const interests = this.getRootAccounts('66');
		const unpaid = Array.from({ length: this.months }, (_, month) => [
			this.texts.head.months[month],
			TownSheet.sum(this.getResultAccounts(['66'], month).map(({ amount }) => amount)) - TownSheet.sum(interests.map(({ in: accountIn, out: accountOut }) => accountOut[month] - accountIn[month]))
		]).filter(([, amount]) => TownSheet.isCent(amount));

		return {
			title: this.texts.places[TownPlaces.BANK],
			subtitle: words.places.subtitles[TownPlaces.BANK] ?? null,
			blocks: [
				{ title: words.from, rows: [TownSheet.isCent(borrowed) ? this.row(texts.loan, borrowed) : this.textRow(texts.loan, texts.none)] },
				{ title: words.to, rows: [...(TownSheet.isCent(repaid) ? [this.row(texts.repaid, repaid)] : []), ...outside] },
				{ title: words.places.debts[root], rows: [this.debtRow(words.start, root, this.getBalance(root, -1)), this.debtRow(words.end, root, this.getBalance(root, this.last))] },
				{ title: texts.interests, rows: unpaid.map(([month, amount]) => this.signedRow(texts.outside.replace('{value}', month), -amount)) }
			],
			note: (outside.length > 0) ? texts.note : null,
			sections: [this.section(words.byAccount, accounts.map(({ account, label, in: accountIn, out: accountOut }) => ({ account, label, amount: TownSheet.sum(accountIn) - TownSheet.sum(accountOut) })), true)]
		};

	}

	/**
	 * La fiche d'un convoi, l'usure (68) ou la quote-part de subvention (747) : ce qui en passe au résultat, mois par mois,
	 * sans que la trésorerie bouge. Elle n'ôte rien à celle de la clôture, qui garde son écriture du dernier jour.
	 */
	getConvoy(root) {

		if(Object.hasOwn(this.payload.balances, root) === false) {
			return null;
		}

		const words = this.words.convoys;
		const outside = this.getOutside(root);

		return (outside.length === 0) ? null : {
			title: words[root].title,
			subtitle: words[root].subtitle,
			blocks: [{ title: words.result, rows: outside.map(([month, amount]) => this.signedRow(words[root].row.replace('{value}', month), amount)) }],
			note: null,
			sections: []
		};

	}

	/**
	 * Le stock, celle du tas devant le hangar : son solde au premier et au dernier jour, que la comptabilité ne compte qu'à
	 * l'inventaire, puis ce que la production stockée (71) en a passé au résultat, mois par mois, comme à la maquette. Les
	 * comptes 3 se comptent au crédit, comme les lieux : un stock y est négatif.
	 */
	getStock() {

		const words = this.words.stock;
		const stored = Array.from({ length: this.months }, (_, month) => [this.texts.head.months[month], TownSheet.sum(this.getResultAccounts([TownSheet.STORED], month).map(({ amount }) => amount))]);

		return {
			title: words.title,
			subtitle: words.subtitle,
			blocks: [
				{ title: words.shed, rows: [this.row(this.words.start, -this.getBalance(TownSheet.STOCK, -1)), this.row(this.words.end, -this.getBalance(TownSheet.STOCK, this.last))] },
				{ title: words.result, rows: stored.filter(([, amount]) => TownSheet.isCent(amount)).map(([month, amount]) => this.signedRow(words.row.replace('{value}', month), amount)) }
			],
			note: null,
			sections: []
		};

	}

	/**
	 * Un lieu dans un mois, la fiche d'un mois du sud quand le ruban le suit : ce qui en est venu et ce qui y est parti, son
	 * montant à la fin du mois d'avant et du mois, dans le sens de son étiquette, puis ses comptes de contrepartie.
	 */
	getPlaceMonth(place, month) {

		const words = this.words;
		const { total, net, accounts } = this.flows.month(place, month);

		const moved = (Math.abs(total.in) >= TownSheet.LEAST || Math.abs(total.out) >= TownSheet.LEAST) ?
			[this.signedRow(words.in, total.in), this.signedRow(words.out, -total.out)] :
			[this.row(words.quiet, 0)];

		const root = Object.keys(TownSheet.DEBTS).find(debt => TownSheet.DEBTS[debt] === place && Object.hasOwn(this.flows.balances, debt)) ?? null;

		const since = (root === null) ?
			{ title: words.since, rows: [this.signedRow(words.before, net.before), this.signedRow(words.after, net.after)] } :
			{ title: words.places.debts[root], rows: [this.debtRow(words.before, root, this.getBalance(root, month - 1)), this.debtRow(words.after, root, this.getBalance(root, month))] };

		return {
			title: words.placeMonth.replace('{place}', this.texts.places[place]).replace('{month}', this.texts.head.months[month]),
			subtitle: null,
			blocks: [{ title: words.month, rows: moved }, since],
			note: null,
			sections: [this.section(words.monthByAccount, accounts.map(({ account, label, net: amount }) => ({ account, label, amount })), true)]
		};

	}

	/**
	 * Les produits ou les charges d'un mois, poste par poste puis compte par compte. Les postes sont les classes à deux
	 * chiffres, que leurs comptes refont au centime : il ne reste rien à ne pas répartir.
	 */
	getPosts(type, month) {

		const words = this.words;
		const texts = words[type];
		const digit = (type === TownScene.INCOME) ? '7' : '6';
		const total = (type === TownScene.INCOME) ? this.result.incomes[month] : this.result.expenses[month];
		const accounts = this.getResultAccounts([digit], month);

		const posts = new Map();

		for(const { account, amount } of accounts) {
			posts.set(account.slice(0, 2), (posts.get(account.slice(0, 2)) ?? 0) + amount);
		}

		const blocks = [{
			title: texts.posts,
			rows: [...posts]
				.filter(([, amount]) => Math.abs(amount) >= TownSheet.LEAST)
				.sort(([, amount1], [, amount2]) => amount2 - amount1)
				.map(([number, amount]) => this.row(words.post.replace('{name}', words.classes[number] ?? words.postNumber.replace('{value}', number)).replace('{class}', number), amount))
		}];

		const share = this.getLastDayShare(month)[type];

		return {
			title: words.titles[type][month],
			subtitle: texts.subtitle.replace('{value}', this.format.format(Math.round(total) || 0)),
			blocks,
			note: (Math.round(share) === 0) ? null : words.closing.lastDay.replace('{value}', this.format.format(Math.round(share))),
			sections: [this.section(texts.accounts, accounts)]
		};

	}

	// La part du dernier jour dans les produits et les charges du mois `month` : nulle hors du dernier mois d'un exercice clos
	getLastDayShare(month) {
		return (this.payload.closing !== undefined && month === this.last) ? this.result.getLastDayShare() : { income: 0, expense: 0 };
	}

	getResult(month) {

		const words = this.words;
		const { income, expense, result, before, after } = this.result.month(month);
		const closes = (this.payload.closing !== undefined && month === this.last);

		// La ligne « Autres écritures » de la carte du dernier jour ouvre cette fiche : ses classes y ont leur nom et le montant
		// que la carte leur donne, qui refont la ligne
		const others = closes ? (TownClosingCard.getLines(this.result.getLastDay()).find(({ class: number }) => number === TownClosingCard.OTHERS) ?? null) : null;

		return {
			title: words.titles.result[month],
			subtitle: null,
			blocks: [
				{ title: words.month, rows: [this.signedRow(words.result.income, income), this.signedRow(words.result.expense, -expense), this.signedRow(words.result.month, result)] },
				{ title: words.since, rows: [this.signedRow(words.before, before), this.signedRow(words.after, after)] }
			],
			note: closes ? words.closing.before.replace('{value}', this.signed.format(Math.round(this.result.getBeforeLastDay()) || 0)) : null,
			sections: (others === null) ? [] : [this.section(words.closing.others, others.classes.map(({ class: number, shown }) => ({ account: number, label: this.texts.result.classes[number], amount: shown })), true, words.closing.classes)]
		};

	}

	getYear() {

		const words = this.words.year;
		const { income, expense, result } = this.result.getClosing();

		return {
			title: words.title,
			subtitle: null,
			blocks: [
				{ title: this.words.from, rows: [this.row(words.income, income), this.row(words.balance, this.treasury.balances[this.last])] },
				{ title: this.words.to, rows: [this.row(words.expense, expense), this.signedRow(words.result, result)] }
			],
			note: null,
			sections: []
		};

	}

	/**
	 * Une classe des écritures du dernier jour, ouverte depuis la carte de ces écritures : ce qu'elle change au résultat, puis
	 * ce que toutes les écritures de ce jour lui changent ensemble.
	 */
	getClosing(number) {

		const lastDay = this.result.getLastDay();
		const line = lastDay.find(({ class: lineNumber }) => lineNumber === number) ?? null;

		if(this.payload.closing === undefined || line === null) {
			return null;
		}

		const words = this.words.closing;
		const texts = this.texts.result;
		const note = words.note.replace('{value}', this.signed.format(this.result.getLastDayTotal()));

		// Les salaires du dernier jour qui inscrivent des rémunérations aux comptes des associés nomment les comptes que les
		// pièces du 64 de ce jour débitent et créditent, toutes et pas les seules rémunérations, pour refaire la charge
		// (`TownLib::getStaffEntries()`), comme à la maquette. Ils prennent le titre des rémunérations quand elles font
		// toute la classe, et gardent sinon le leur, avec la part des rémunérations et le reste sous la charge
		// (`getStaffShare()`)
		const remunerations = (number === TownSheet.STAFF) ? this.getRemunerations() : null;
		const share = (number === TownSheet.STAFF) ? this.getStaffShare() : null;
		const remunerated = this.words.remunerations;

		const rows = [this.signedRow((number.startsWith('7') ? words.income : words.expense).replace('{value}', number), line.effect)];

		if(share !== null && share.whole === false) {
			rows.push(this.signedRow(remunerated.among, -share.remunerated), this.signedRow(remunerated.rest, -share.rest, TownSheet.getDigits(share.rest)));
		}

		return {
			title: (share !== null && share.whole) ? remunerated.title : texts.classes[number],
			subtitle: texts.entry,
			blocks: [{ title: texts.effect, rows }],
			note: (remunerations === null) ? note : ((share.whole ? remunerated.note : remunerated.shared).replace('{value}', this.format.format(Math.round(remunerations.amount))) +' '+ note),
			sections: (remunerations === null) ? [] : [this.section(remunerated.debited, this.payload.result.staff.debited), this.section(remunerated.credited, this.payload.result.staff.credited)]
		};

	}

	// La part d'un montant dans un total, en pour cent arrondi
	static share(value, total) {
		return (total === 0) ? 0 : Math.round(value / total * 100);
	}

	getQuay() {

		const words = this.words.quay;
		const { families, total, vat, other } = this.purchases.summary(this.last);
		const settled = -this.flows.month(TownPurchases.PLACE, this.last).net.after || 0;

		return {
			title: this.texts.purchases.title,
			subtitle: null,
			blocks: [
				{ title: words.families, rows: families.map(([family, paid]) => this.textRow(this.texts.families[family], words.share.replace('{value}', this.format.format(Math.round(paid) || 0)).replace('{share}', TownSheet.share(paid, total)))) },
				{ title: words.settled, rows: [this.row(words.total, total), this.row(words.vat, vat), this.row(words.other, other), this.row(words.sum, settled)] }
			],
			note: null,
			sections: []
		};

	}

	getFamily(family) {

		const words = this.words.family;
		const { families, total } = this.purchases.summary(this.last);
		const paid = families.find(([key]) => key === family)[1];
		const { accounts } = this.purchases.flows.places[family];

		const months = Array.from({ length: this.months }, (_, month) => this.purchases.month(family, month));

		return {
			title: this.texts.families[family],
			subtitle: words.subtitle.replace('{value}', this.format.format(Math.round(paid) || 0)).replace('{share}', TownSheet.share(paid, total)),
			blocks: [{ title: words.months, rows: months.map(({ paid: monthPaid, refunded }, month) => this.row(this.texts.head.months[month], monthPaid - refunded)) }],
			note: null,
			sections: [this.section(words.accounts, accounts.map(({ account, label, in: accountIn, out: accountOut }) => ({ account, label, amount: TownSheet.sum(accountOut) - TownSheet.sum(accountIn) })))]
		};

	}

	/**
	 * L'étalage d'un jeu sur l'exercice : chacune de ses lignes, les autres ensemble, ce qui n'a ni espèce ni produit et le
	 * total, que ces rangs refont au centime.
	 */
	getStall(set) {

		const texts = this.texts.sales;
		const { top, others, none, total } = this.sales.summary(set, this.last);

		const rows = top.map(([name, sold]) => this.row(name, sold));

		if(others !== null) {
			rows.push(this.row(texts.others[set], others));
		}

		if(none !== null) {
			rows.push(this.row(texts.none[set], none));
		}

		rows.push(this.row(texts.total, total));

		return {
			title: texts.title,
			subtitle: null,
			blocks: [{ title: texts.by[set], rows }],
			note: texts.note,
			sections: []
		};

	}

	/**
	 * Une pile de l'étalage : ce que sa ligne a vendu sur l'exercice, sa quantité quand elle n'a qu'une unité, et son mois le
	 * plus fort ; ou, pour la pile des autres, ce qu'ils ont vendu ensemble et leur part du jeu.
	 */
	getPile(set, rank) {

		if(this.sales.has() === false) {
			return null;
		}

		const words = this.texts.sheet.sales;
		const { top, others, none, total } = this.sales.summary(set, this.last);

		if(rank === TownSales.OTHERS) {

			return (others === null) ? null : {
				title: this.texts.sales.others[set],
				subtitle: null,
				blocks: [{ title: words.year, rows: [this.row(words.sold, others), this.textRow(words.shares[set], words.percent.replace('{value}', TownSheet.share(others, total - (none ?? 0))))] }],
				note: null,
				sections: []
			};

		}

		const index = Number(rank);

		if(Number.isInteger(index) === false || index < 0 || index >= top.length) {
			return null;
		}

		const rows = [this.row(words.sold, top[index][1])];
		const quantity = this.texts.sales.quantities[set][index];

		if(quantity !== null) {
			rows.push(this.textRow(words.quantity, quantity));
		}

		const months = this.payload.sales[set].top[index].months;
		const best = months.indexOf(Math.max(...months));

		if(months[best] >= TownSheet.LEAST) {
			rows.push(this.row(words.best.replace('{value}', this.texts.head.months[best]), months[best]));
		}

		return {
			title: top[index][0],
			subtitle: words.ranks[set][index],
			blocks: [{ title: words.year, rows }],
			note: null,
			sections: []
		};

	}

	getLowest() {

		const words = this.words.lowest;
		const { lowest } = this.payload.treasury;
		const month = this.payload.financialYear.months.indexOf(lowest.date.slice(0, 7));

		return {
			title: words.title,
			subtitle: words.subtitle,
			blocks: [
				{ title: words.day, rows: [this.row(words.balance, lowest.balance)] },
				{ title: words.around, rows: [this.row(this.words.before, this.treasury.start(month)), this.row(this.words.after, this.treasury.balances[month])] }
			],
			note: null,
			sections: []
		};

	}

	getPresident() {
		return { title: this.words.president.title, subtitle: null, blocks: [], note: null, sections: [] };
	}

	// Ce que la remorque livre dans l'exercice, celui que le tracteur rapporte du dépôt (`TownVehicles.getEquipments()`)
	getTrailer() {

		if(this.payload.assets === undefined) {
			return null;
		}

		const equipments = TownVehicles.getEquipments(this.payload.assets, this.months).filter(asset => asset !== undefined);

		if(equipments.length === 0) {
			return null;
		}

		const words = this.words.assets;

		return {
			title: words.trailer,
			subtitle: null,
			blocks: [{ title: words.arriving, rows: TownSheet.getByLabel(equipments).map(({ label, value }) => this.row(label, value)) }],
			note: null,
			sections: []
		};

	}

	/**
	 * Écrit la fiche de `key` dans la carte `card`, défilée en haut. Les libellés viennent de la charge et s'écrivent en
	 * texte, jamais en balisage.
	 */
	render(card, key) {

		const sheet = this.get(key);

		card.qs('[data-town-sheet-title]').textContent = sheet.title;
		card.qs('[data-town-sheet-subtitle]').textContent = sheet.subtitle ?? '';

		const elements = [];
		const blocks = sheet.blocks.filter(({ rows: blockRows }) => blockRows.length > 0);

		// Une fiche sans rang, comme celle de la présidente, n'a pas de liste, dont le filet resterait seul sous le titre
		if(blocks.length > 0) {

			const rows = document.createElement('div');
			rows.className = 'util-rows';

			for(const { title, rows: blockRows } of blocks) {
				rows.append(TownSheet.getLabel(title), ...blockRows.map(row => TownSheet.getRow(row.label, null, row.value, row.negative)));
			}

			elements.push(rows);

		}

		if(sheet.note !== null) {

			const note = document.createElement('p');
			note.className = 'util-annotation util-annotation-long';
			note.textContent = sheet.note;

			elements.push(note);

		}

		for(const section of sheet.sections.filter(({ items }) => items.length > 0)) {
			elements.push(this.getSection(section));
		}

		const body = card.qs('[data-town-sheet-body]');
		body.replaceChildren(...elements);
		body.scrollTop = 0;

	}

	/**
	 * Une section de comptes telle que la carte la montre : les `VISIBLE` premiers, les suivants repliés sous leur nombre
	 * et leur somme (`more`, null sans suite), puis le total de tous quand il y en a plus d'un (`total`, null sinon).
	 */
	getFold({ title, items }) {

		const rest = items.slice(TownSheet.VISIBLE);
		const sum = list => TownSheet.sum(list.map(({ amount }) => amount));

		return {
			title,
			visible: items.slice(0, TownSheet.VISIBLE),
			more: (rest.length > 0) ? { count: rest.length, plural: (rest.length > 1), amount: sum(rest), items: rest } : null,
			total: (items.length > 1) ? { count: items.length, amount: sum(items) } : null
		};

	}

	// Une section de comptes, écrite d'après son repli (`getFold()`)
	getSection(section) {

		const { title, visible, more, total } = this.getFold(section);

		const write = value => (section.signed ? this.signed : this.format).format(Math.round(value) || 0);
		const negative = value => (Math.round(value) || 0) < 0;
		const getRow = ({ account, label, amount }) => TownSheet.getRow(label, account, write(amount), negative(amount));

		const element = document.createElement('div');
		element.className = 'util-rows';
		element.append(TownSheet.getLabel(title), ...visible.map(getRow));

		// Les comptes repliés restent des rangs de la section, dans un repli
		if(more !== null) {

			const details = document.createElement('details');
			details.className = 'town-scene-sheet-more';

			const summary = document.createElement('summary');
			summary.textContent = section.counts.more[more.plural ? 1 : 0].replace('{value}', more.count).replace('{amount}', write(more.amount));

			details.append(summary, ...more.items.map(getRow));
			element.append(details);

		}

		if(total !== null) {

			const row = TownSheet.getRow(section.counts.count.replace('{value}', total.count), null, write(total.amount), negative(total.amount));
			row.classList.add('town-scene-sheet-total');

			element.append(row);

		}

		return element;

	}

	static getLabel(text) {

		const element = document.createElement('div');
		element.className = 'util-label';
		element.textContent = text;

		return element;

	}

	/**
	 * Un rang de la fiche : son libellé, qui revient à la ligne s'il est trop long pour se lire en entier, et le numéro de
	 * compte dessous, ou rien quand `account` est null, puis son montant déjà écrit, en rouge s'il est négatif.
	 */
	static getRow(label, account, value, negative) {

		const element = document.createElement('div');
		element.className = 'util-row';

		const name = document.createElement('div');

		const text = document.createElement('div');
		text.textContent = label;
		name.append(text);

		if(account !== null) {
			const number = document.createElement('div');
			number.className = 'util-annotation';
			number.textContent = account;
			name.append(number);
		}

		const amount = document.createElement('span');
		amount.textContent = value;
		amount.classList.toggle('town-scene-negative', negative);

		element.append(name, amount);

		return element;

	}

}
