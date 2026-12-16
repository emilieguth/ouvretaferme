/**
 * L'étal (`StallUi`) : toucher une carte met son produit au bon, la ligne ouverte du bon montre son pavé dans une feuille.
 *
 * Les champs de la ligne sont ceux de la liste qu'il remplace, et la saisie celle du pavé (`SellingKeypad`, keypad.js).
 * Ce qui recalcule sans `input` (un cadenas, le colisage retiré, la remise effacée) passe par un clic : le bon se relit
 * après chaque `input` et chaque clic qu'il reçoit.
 *
 * Le pavé d'une ligne vit dans sa ligne, caché, et passe dans la feuille du pavé (`#stall-keypad-sheet`) quand elle
 * s'ouvre : ses champs se lisent par `getKeypad()`, jamais depuis la ligne.
 */
class SellingStall extends SellingKeypad {

	// La copie du pavé de la ligne ouverte, prise à l'ouverture : le bon la lit jusqu'à OK (`getSaved()`)
	static saved = null;

	// La carte qui a ouvert le pavé, où le clavier revient à la fermeture ; ouvert depuis le bon, le pavé y rend le
	// clavier au crayon de sa ligne
	static opener = null;

	// Si ce qui a ouvert le pavé portait l'anneau de focus, parce qu'on y est venu au clavier : à la fermeture, il ne le
	// reprend que dans ce cas. Ouvert à la souris puis rempli au clavier, le pavé rend la main sans anneau.
	static openerRing = false;

	// La tête et le pied du panneau, dont la hauteur borne le bon
	static observer = null;

	// Le catalogue dont les cartes montrent les prix : elles se relisent quand le jeton du catalogue change
	static catalog = null;

	static init(stall) {

		// Un étal ne s'initialise qu'une fois : le rendu d'un nœud qui le contient rejoue son onrender (`parseRender()`,
		// lime.js), alors que sa feuille est déjà passée dans le formulaire. Rejouée, l'initialisation retirerait la feuille
		// et poserait à sa place le texte « null », sans pavé à ouvrir. Un nouveau rendu de l'étal est un nouveau nœud.
		if(stall.dataset.stallInit !== undefined) {
			return;
		}

		stall.dataset.stallInit = '1';

		const form = stall.closest('form');
		const sheet = stall.qs('#stall-keypad-sheet');

		// La feuille du pavé passe hors de .panel-body, dans le formulaire, qui reste quand la vente se recharge pour un
		// autre client : celle du rendu précédent part avant
		if(form !== null) {
			form.qs(':scope > #stall-keypad-sheet')?.remove();
			form.append(sheet);
		}

		// Le pavé est dans le bon ou dans sa feuille : les deux écoutent la saisie
		this.listen(stall.qs('#stall-ticket'));
		this.listen(sheet);

		// En capture, comme l'écouteur délégué de item.js : le palier se pose avant que le champ calcule le montant
		// (`Item.recalculateLock()`), sinon le montant reste au prix de base
		sheet.addEventListener('input', e => this.recalculateSteps(e.target), true);

		// Les cartes et le crayon d'une ligne se touchent aussi par Entrée, comme dans le pavé la croix d'une case et les
		// boutons qui posent le colisage et la remise. Le bon est dans l'étal, la feuille hors de lui.
		stall.addEventListener('keydown', e => this.enter(e));
		this.listenSheet(sheet);

		// Le navigateur valide aussi les champs d'une ligne fermée, qu'il ne peut pas montrer : la ligne s'ouvre.
		stall.closest('form')?.addEventListener('invalid', e => {

			const row = e.target.closest('.stall-row');

			if(row !== null) {
				this.open(row);
			}

		}, true);

		// Le blocage du défilement que les feuilles posent se lève avec le panneau, fermé ou purgé par l'envoi, et
		// l'observation de sa tête et de son pied s'arrête : purgé, il est déjà retiré de la page quand sa fermeture part,
		// que seul un écouteur posé sur lui reçoit. Le pavé ouvert rentre dans sa ligne.
		stall.closest('.panel')?.addEventListener('panelClose', () => {
			this.close();
			document.body.classList.remove('util-sheet-open');
			this.observer?.disconnect();
		}, {once: true});

		// Le rang de chaque carte dans sa catégorie, où elle revient en quittant le tableau des dernières compositions
		stall.querySelectorAll('.stall-card').forEach((card, rank) => card.dataset.rank = rank);

		// Un nouveau rendu de l'étal, pour un autre client, s'ouvre sans catalogue, aux prix du client
		this.catalog = null;

		const catalogs = this.getSuggestions().filter(one => one.value.startsWith('catalog:')).map(one => one.value.slice(8));

		// Le jeton d'un catalogue posé d'office (`StallUi::getTokens()`) en montre les prix dès qu'ils arrivent, même si
		// une recherche est passée avant eux
		if(catalogs.length > 0) {
			Item.loadSearchCatalogs(catalogs).then(() => {
				if(this.getFilters().catalog !== undefined) {
					this.catalog = null;
					this.search();
				}
			});
		}

		this.resize(stall);
		this.refresh();

		// La tête et le pied du panneau changent de hauteur après leur premier rendu, comme le pied quand ses fontes sont
		// chargées : la feuille du bon se recale entre eux, sinon elle passe sous le pied
		const panel = stall.closest('.panel');

		this.observer?.disconnect();
		this.observer = new ResizeObserver(() => this.resize(stall));

		panel?.qsa('.panel-header, .panel-footer', node => this.observer.observe(node));

		// Le corps repeint, le pavé ouvert rentrerait dans une ligne qui n'est plus là : il y rentre avant. Le panneau garde
		// son nœud quand la vente se recharge pour un autre client : l'écouteur n'y est posé qu'une fois.
		if(panel !== null && panel.dataset.stallPaint === undefined) {
			panel.dataset.stallPaint = '1';
			panel.addEventListener('panelBeforePaint', () => this.close());
		}

	}

	// Sous 992 px, la feuille du bon s'ouvre entre la tête et le pied du panneau, qui collent tous deux (stall.css)
	static resize(stall) {

		const panel = stall.closest('.panel');

		if(panel === null) {
			return;
		}

		const top = panel.qs('.panel-header')?.getBoundingClientRect().height ?? 0;
		const bottom = panel.qs('.panel-footer')?.getBoundingClientRect().height ?? 0;

		stall.style.setProperty('--stall-top', top +'px');
		stall.style.setProperty('--stall-bottom', bottom +'px');

	}

	// Entrée touche ce qui se touche au doigt. Dans un champ du pavé, Entrée vaut OK : le formulaire ne part pas avec une
	// saisie que le bon ne montre pas.
	static enter(e) {

		if(e.key === 'Enter' && e.target.matches('.stall-card, .stall-row-edit')) {
			e.preventDefault();
			e.target.click();
			return;
		}

		super.enter(e);

	}

	static isOpen() {
		return this.getOpenRow() !== null;
	}

	// Le pavé de la ligne ouverte
	static getCurrent() {

		const row = this.getOpenRow();

		return (row === null) ? null : this.getKeypad(row);

	}

	/**
	 * Le prix suit les paliers quand la quantité se tape au pavé, comme sous le + d'une carte. La table des paliers et le
	 * prix de base restent sur la ligne (`StallUi`), que le pavé ouvert a quittée pour sa feuille : l'écouteur délégué de
	 * item.js, qui les cherche parmi les parents du champ, ne l'atteint plus.
	 */
	static recalculateSteps(field) {

		const row = this.getOpenRow();

		if(
			row === null ||
			field.matches('input[name^="number"]') === false ||
			row.dataset.priceSteps === undefined ||
			row.dataset.unitPrice === undefined
		) {
			return;
		}

		Item.recalculateSteps(field, row, this.getKeypad(row));

	}

	// OK referme le pavé et garde ce qui a été tapé
	static validate() {
		this.close(true);
	}

	static getStall() {
		return qs('#stall');
	}

	static getRow(product) {
		return qs('#stall-row-'+ product);
	}

	static getOpenRow() {
		return qs('#stall-rows .util-basket-row-open');
	}

	/**
	 * Le pavé que le bon lit : celui de la ligne, ou pour la ligne ouverte sa copie prise à l'ouverture, que seul OK
	 * remplace par ce qui a été tapé.
	 */
	static getSaved(row) {
		return (this.saved !== null && row.classList.contains('util-basket-row-open')) ? this.saved : this.getKeypad(row);
	}

	static getSheet() {
		return qs('#stall-keypad-sheet');
	}

	/**
	 * Le pavé d'une ligne, dans la ligne ou, ouverte, dans la feuille du pavé.
	 */
	static getKeypad(row) {
		return row.qs(':scope > .util-keypad') ?? (row.classList.contains('util-basket-row-open') ? this.getSheet()?.qs('.util-keypad') ?? null : null);
	}

	static isWide() {
		return window.matchMedia('(min-width: 992px)').matches;
	}

	/**
	 * Toucher une carte ouvre le pavé de sa ligne. Une carte qui n'est pas au bon y entre, Vendu vide, et sa ligne en
	 * repart si le pavé se referme sans quantité (`close()`). Dans la gamme d'une caisse, le toucher retient le produit à
	 * son prix sans ouvrir le pavé, et retire un produit retenu.
	 */
	static touch(card) {

		if(this.isRange()) {

			const row = this.getRow(card.dataset.product);

			if(row === null) {
				this.add(card);
			} else {
				this.remove(row);
			}

			return;

		}

		const row = this.getRow(card.dataset.product) ?? this.add(card);

		this.open(row, card);

	}

	/**
	 * La gamme d'une caisse (`StallUi::isRange()`) : une ligne retenue n'a pas forcément de quantité, et rien n'a de
	 * montant.
	 */
	static isRange() {
		return this.getStall()?.dataset.range === '1';
	}

	// Le bouton du pavé d'une carte retenue dans la gamme d'une caisse, dans la carte, dont le toucher la retirerait
	static openCard(e, button) {

		e.stopPropagation();

		const card = button.closest('.stall-card');
		const row = this.getRow(card.dataset.product);

		if(row !== null) {
			this.open(row, card);
		}

	}

	/**
	 * − et + d'une carte : un colis ou une unité de moins ou de plus, sans ouvrir le pavé, et à zéro la ligne quitte le
	 * bon. « +1 » met au bon une carte qui n'y est pas, et passe le focus au + qui le remplace. Sur un retour, une quantité
	 * négative, le pavé s'ouvre, comme au toucher de la carte.
	 */
	static step(e, button, delta) {

		// Le bouton est dans la carte, dont le toucher ouvrirait le pavé
		e.stopPropagation();

		const card = button.closest('.stall-card');
		const row = this.getRow(card.dataset.product) ?? (delta > 0 ? this.add(card) : null);

		// La ligne ouverte ne change que par son pavé, jusqu'à OK
		if(row === null || row.classList.contains('util-basket-row-open')) {
			return;
		}

		const field = this.getKeypad(row).qs('[name^="number["]');
		const number = parseFloat(field.value || 0);

		if(number < 0) {
			this.open(row, card);
			return;
		}

		// Au poids, le pas est le multiple de vente du produit, que la carte porte (`StallUi::getLine()`)
		const next = round(number + delta * parseFloat(card.dataset.step ?? 1), 4);

		if(next > 0) {
			this.write(field, String(next));
			this.refresh();
			// « +1 » disparait quand le produit entre au bon : le focus passe au + qui prend sa place, avec son contour
			// quand le geste vient du clavier (un clic du clavier a un detail à 0)
			if(button.classList.contains('stall-card-add')) {
				card.qs('.stall-card-step:last-child').focus({preventScroll: true, focusVisible: e.detail === 0});
			}
		} else {
			// Le − disparait avec la ligne : le clavier revient sur la carte
			this.remove(row);
			card.focus({preventScroll: true});
		}

	}

	/**
	 * La ligne du bon d'une carte, refaite sur le gabarit de sa forme et la retouche qu'elle porte (`StallUi::getRowPatch()`).
	 * Tout s'écrit en valeur d'attribut ou en texte, jamais en balisage : un nom de produit reste un texte.
	 */
	static build(card) {

		const template = this.getRowTemplate(card);
		const row = template.content.firstElementChild.cloneNode(true);
		const nodes = [row, ...row.querySelectorAll('*')];

		this.patch(card, template, position => nodes[position]);

		return row;

	}

	/**
	 * Le seul champ de la ligne qui répond à `selector`, sans ses enfants : le jeton d'un catalogue lit le champ du prix de
	 * chaque carte qui a une offre, sans refaire autant de lignes entières.
	 */
	static buildField(card, selector) {

		const template = this.getRowTemplate(card);
		const root = template.content.firstElementChild;
		const nodes = [root, ...root.querySelectorAll('*')];
		const found = nodes.findIndex(node => node.matches(selector));

		if(found === -1) {
			return null;
		}

		const field = nodes[found].cloneNode(false);

		this.patch(card, template, position => (position === found) ? field : null);

		return field;

	}

	static getRowTemplate(card) {
		return this.getStall().qs('template[data-row-shape="'+ card.dataset.rowShape +'"]');
	}

	// Les valeurs passent par le nœud d'attribut, qui garde l'espace de noms de xlink:href sous <use>
	static patch(card, template, getNode) {

		Object.entries(JSON.parse(template.dataset.rowIds)).forEach(([position, names]) => {

			const node = getNode(parseInt(position));

			if(node !== null) {
				names.forEach(name => {
					const attribute = node.getAttributeNode(name);
					attribute.value = attribute.value.replaceAll('{id}', card.dataset.product);
				});
			}

		});

		JSON.parse(card.dataset.row).forEach(([position, name, value]) => {

			const node = getNode(position);

			if(node === null) {
				return;
			}

			if(name.startsWith('#')) {
				node.childNodes[parseInt(name.substring(1))].textContent = value;
			} else {
				node.getAttributeNode(name).value = value;
			}

		});

	}

	static add(card) {

		const row = this.build(card);

		qs('#stall-rows').append(row);
		row.parseRender();

		// Sans clavier du système au doigt : le pavé écrit dans les champs
		if(document.body.dataset.touch === 'yes') {
			row.qsa('.util-keypad-fields input', node => node.inputMode = 'none');
		}

		const searchCatalog = this.getFilters().catalog ?? null;

		if(searchCatalog !== null) {
			const [price, priceInitial, hasOffer] = Item.getCatalogPrice(row, searchCatalog);
			if(hasOffer) {
				Item.writeFieldsPrice(row, price, priceInitial);
			}
		}

		this.refresh();

		return row;

	}

	/**
	 * La ligne s'ouvre : son pavé passe dans la feuille du pavé, sous la vignette, le nom et le stock du produit, et la
	 * ligne et sa carte le disent (`util-basket-row-open`, `stall-card-open`). Le pavé d'une autre ligne rentre d'abord
	 * dans la sienne. Une copie du pavé garde les valeurs d'avant, que le bon lit jusqu'à OK. `card` est la carte touchée,
	 * vide quand la ligne s'ouvre depuis le bon.
	 */
	static open(target, card = null) {

		const row = target.closest('.stall-row');
		const sheet = this.getSheet();

		if(row.classList.contains('util-basket-row-open') === false) {

			// Lu avant que le pavé d'une autre ligne se referme et rende le focus à sa carte
			const ring = document.activeElement.matches(':focus-visible');

			if(this.getOpenRow() !== null) {
				this.close();
			}

			this.opener = card;
			this.openerRing = ring;
			this.keyboard = false;

			const keypad = row.qs(':scope > .util-keypad');
			const head = sheet.qs('.util-sheet-head');

			// Une copie d'un champ garde sa valeur du moment
			this.saved = keypad.cloneNode(true);

			row.classList.add('util-basket-row-open');
			qs('#stall-card-'+ row.dataset.product)?.classList.add('stall-card-open');

			head.qs('.selling-keypad-vignette').innerHTML = row.qs(':scope > span').innerHTML;
			head.qs('.selling-keypad-title > h3').innerHTML = row.qs('.stall-row-name > b').innerHTML;

			keypad.qsa(':scope > .stall-keypad-stock', stock => head.qs('.selling-keypad-title').append(stock));
			keypad.qs('.stall-keypad-holder').append(qs('#stall-keys'));

			sheet.qs('.util-sheet-body').append(keypad);
			sheet.hidden = false;

			// Le bon lit la copie dès l'ouverture : la ligne d'une carte touchée hors du bon n'y entre qu'à OK
			this.refresh();

			document.body.classList.add('util-sheet-open');

			// Au bureau, le bon reste en vue à côté de la feuille quand il est ouvert, et la ligne touchée y vient en vue ;
			// bon fermé, le défilement ne bouge rien
			if(this.isWide()) {
				row.scrollIntoView({block: 'nearest'});
			}

		}

		this.refreshLock();
		this.getFreeField(this.getKeypad(row))?.focus({preventScroll: true});

	}

	/**
	 * Le pavé rentre dans sa ligne et la feuille se referme. Seul OK (`commit`) garde ce qui a été tapé : autrement, la
	 * copie prise à l'ouverture reprend sa place, avec les valeurs d'avant. Une ligne sans quantité n'est pas un article,
	 * et quitte le bon : la marque d'ouverture tombe avant, pour que `remove()` ne referme pas une seconde fois.
	 */
	static close(commit = false) {

		const sheet = this.getSheet();
		const row = this.getOpenRow();

		// Un champ numérique qui ne sait pas lire sa saisie (« 8. » dans une autre langue, un séparateur collé) rend une
		// valeur vide, que la ligne prendrait pour une quantité nulle : OK refuse, le champ garde le focus
		const unreadable = (commit && row !== null) ? Array.from(this.getKeypad(row).querySelectorAll('input.util-keypad-input')).find(field => field.validity.badInput) : undefined;

		if(unreadable !== undefined) {
			MainJuiciness.refuse(unreadable.closest('.util-keypad-field'));
			unreadable.focus();
			return;
		}

		qsa('#stall-rows .util-basket-row-open', node => node.classList.remove('util-basket-row-open'));
		qsa('#stall .stall-card-open', card => card.classList.remove('stall-card-open'));

		const keys = qs('#stall-keys');

		if(keys !== null) {
			qs('#stall-keys-home').append(keys);
		}

		this.keyField = null;

		if(sheet === null) {
			return;
		}

		const keypad = sheet.qs('.util-sheet-body > .util-keypad');

		if(keypad !== null && row !== null) {
			sheet.qsa('.selling-keypad-title > .stall-keypad-stock', stock => keypad.append(stock));
			// À sa place, avant le champ du produit : util-basket-row-fold suit la fin de la ligne
			row.qs(':scope > [name^="product["]').before(keypad);

			if(commit === false && this.saved !== null) {
				keypad.replaceWith(this.saved);
			}

		}

		this.saved = null;

		sheet.hidden = true;

		// La feuille du bon, ouverte au téléphone sous celle du pavé, garde le défilement de la page bloqué
		if(this.isWide() || qs('#stall-ticket')?.hidden !== false) {
			document.body.classList.remove('util-sheet-open');
		}

		if(row !== null && this.isRange() === false && parseFloat(this.getKeypad(row).qs('[name^="number["]').value || 0) === 0) {
			this.remove(row);
		} else {
			this.refresh();
		}

		// Comme toute feuille, le pavé rend le clavier à ce qui l'a ouvert, et à la carte quand la ligne a quitté le bon
		if(row !== null) {
			const opener = (this.opener === null && row.isConnected) ? row.qs('.stall-row-edit') : (this.opener ?? qs('#stall-card-'+ row.dataset.product));
			opener?.focus({preventScroll: true, focusVisible: this.keyboard && this.openerRing});
		}

		this.opener = null;

	}

	static remove(row) {

		const open = row.classList.contains('util-basket-row-open');

		// Le pavé d'une autre ligne reste ouvert quand − retire celle-ci
		if(open) {
			this.close();
		}

		row.remove();
		this.refresh();

		// Retirer, dans la tête du pavé, retire la ligne où `close()` vient de rendre le clavier
		if(open) {
			qs('#stall-card-'+ row.dataset.product)?.focus({preventScroll: true, focusVisible: this.keyboard && this.openerRing});
		}

	}

	// Le bouton du pied ouvre le bon et le referme, et reste marqué tant qu'il est ouvert
	static toggleTicket() {

		if(qs('#stall-ticket').hidden) {
			this.openTicket();
		} else {
			this.closeTicket();
		}

	}

	static openTicket() {

		const ticket = qs('#stall-ticket');

		// La tête du panneau a pu changer de hauteur depuis l'ouverture, avec la largeur de l'écran
		this.resize(this.getStall());

		ticket.hidden = false;
		qsa('.stall-submit-ticket', node => node.classList.add('btn-chosen'));

		// Au bureau, le bon est à côté du panneau, qui garde la main : ni le défilement ni le focus ne lui sont pris
		if(this.isWide() === false) {
			document.body.classList.add('util-sheet-open');
			ticket.qs('.util-sheet-panel').focus();
		}

	}

	static closeTicket() {

		qs('#stall-ticket').hidden = true;
		qsa('.stall-submit-ticket', node => node.classList.remove('btn-chosen'));
		document.body.classList.remove('util-sheet-open');

	}

	// Échap ferme d'abord la liste de la recherche et vide le mot tapé, jetons gardés, puis referme le pavé ouvert : ni la
	// liste refermée ni le champ vidé ne ferment la vente. L'appui retenu ici n'atteint pas l'omnibox, dont la fermeture se
	// fait donc ici. La feuille du bon se ferme ensuite par sa croix, que Lime.Escape.closeSheet() presse avant le panneau.
	static closeEscape() {

		const search = qs('#stall-search .util-omnibox-input');

		if(search !== null && document.activeElement === search) {

			const box = search.closest('#stall-search');

			if(search.value !== '' || box.qs('.util-omnibox-list.is-open') !== null) {

				search.value = '';

				UtilOmnibox.dismiss(box);
				this.search();

				return true;

			}

		}

		// Échap, que Lime.Escape arrête avant la feuille, est un geste du clavier
		if(this.getOpenRow() !== null) {
			this.keyboard = true;
			this.close();
			return true;
		}

		return false;

	}

	/**
	 * Une touche du pavé (`MainKeypad.press()`), et Retirer, dans la tête de la feuille, qui retire la ligne du bon.
	 */
	static press(button) {

		if(button.dataset.key === 'trash') {
			this.remove(this.getOpenRow());
			return;
		}

		super.press(button);

	}

	/**
	 * Le bon relu : le détail et le montant de chaque ligne, la pastille de chaque carte, le total.
	 */
	static refresh() {

		const stall = this.getStall();

		if(stall === null) {
			return;
		}

		const rows = qsa('#stall-rows > .stall-row');
		const range = this.isRange();
		let amount = 0;

		qsa('#stall .stall-card.stall-card-in', card => {
			if(this.getRow(card.dataset.product) === null) {
				this.writeCard(card, null);
			}
		});

		rows.forEach(row => {

			this.getKeypad(row).qsa('[name^="unitPrice["], [name^="unitPriceDiscount["], [name^="price["]', field => this.formatPrice(field));
			this.markReplaced(this.getKeypad(row));

			const saved = this.getSaved(row);
			const price = parseFloat(saved.qs('[name^="price["]').value);
			amount += isNaN(price) ? 0 : price;

			// Une carte touchée hors du bon n'y entre qu'à OK
			row.classList.toggle('hide', range === false && saved !== this.getKeypad(row) && saved.qs('[name^="number["]').value === '');

			const card = qs('#stall-card-'+ row.dataset.product);

			this.writeRow(stall, row, saved, price);
			this.writeCard(card, row, saved);
			this.writeKeypadStock(card, row);

		});

		// Une ligne au poids ouverte sans quantité n'est pas encore un article
		const count = range ? rows.length : [...rows].filter(row => this.getSaved(row).qs('[name^="number["]').value !== '').length;
		const articles = range ?
			((count > 1) ? stall.dataset.labelProducts : stall.dataset.labelProduct).replace('{value}', count) :
			((count > 1) ? stall.dataset.labelArticles : stall.dataset.labelArticle).replace('{value}', count);
		const total = (money(amount) +' '+ stall.dataset.taxes).trim();

		qsa('.stall-articles', node => node.textContent = articles);
		qsa('.stall-amount', node => node.textContent = total);

		// Un bon dont aucune ligne n'est en vue dit son vide
		const shown = [...rows].filter(row => row.classList.contains('hide') === false).length;

		qs('#stall-rows-empty').classList.toggle('hide', shown > 0);

		// Le pied d'une composition porte la valeur sur sa jauge
		if(qs('.items-submit-composition')) {
			qs('#items-submit-price').textContent = money(amount);
			SellingComposition.update(amount);
		}

		this.updateReplacement();

	}

	/**
	 * Case cochée, la vente d'un panier dit ce qu'elle vaudra une fois le panier remplacé par ses articles : la valeur
	 * d'un panier multipliée par le nombre de paniers du bon, après la remise du client, ou de la plus forte à la plus
	 * faible remise quand les clients n'ont pas la même, et le pied du bon le reprend. Sans composition, la ligne garde
	 * son texte.
	 */
	static updateReplacement() {

		const replacement = qs('#sale-basket-replacement');

		if(replacement === null) {
			return;
		}

		const checked = replacement.qs('[name="basketReplace"]').checked;
		const line = replacement.qs('.sale-basket-replacement-value');

		line.classList.toggle('hide', checked === false);

		if(replacement.dataset.value === undefined) {
			line.textContent = replacement.dataset.label;
			return;
		}

		// Le nombre de paniers de chaque ligne du bon, colis compris, comme `CompositionLib::buildReplacement()` le compte
		let baskets = 0;

		qsa('#stall-rows > .stall-row', row => {

			const saved = this.getSaved(row);
			const number = parseFloat(saved.qs('[name^="number["]').value.replace(',', '.'));
			const packaging = parseFloat((saved.qs('[name^="packaging["]')?.value ?? '').replace(',', '.'));

			baskets += (isNaN(number) ? 0 : number) * (isNaN(packaging) ? 1 : packaging);

		});

		// La remise ne porte que sur la part remisable. Le centime s'arrondit au plus proche, et le demi-centime vers le haut, ce que l'écart du flottant ferait sinon tomber vers le bas
		const value = parseFloat(replacement.dataset.value) * baskets;
		const valueDiscountable = parseFloat(replacement.dataset.valueDiscountable) * baskets;
		const discounted = discount => Math.round((value - valueDiscountable * parseInt(replacement.dataset[discount]) / 100) * 100 + 0.000001) / 100;

		line.textContent = replacement.dataset.label
			.replace('{value}', money(discounted('discountMin')))
			.replace('{min}', money(discounted('discountMax')))
			.replace('{max}', money(discounted('discountMin')));

		// Case cochée, le pied du bon dit ce que la vente contiendra et vaudra, comme la ligne de la case (retour du 2026-12-06)
		const stall = this.getStall();

		if(checked === false || stall === null) {
			return;
		}

		// Sans panier au bon, la vente n'aura aucun article
		const articles = (baskets > 0) ? parseInt(replacement.dataset.articles) : 0;
		const amount = (discounted('discountMin') === discounted('discountMax')) ?
			money(discounted('discountMin')) :
			stall.dataset.labelRange.replace('{min}', money(discounted('discountMax'))).replace('{max}', money(discounted('discountMin')));

		qsa('.stall-articles', node => node.textContent = ((articles > 1) ? stall.dataset.labelArticles : stall.dataset.labelArticle).replace('{value}', articles));
		qsa('.stall-amount', node => node.textContent = (amount +' '+ stall.dataset.taxes).trim());

	}

	/** La date ou les clients du formulaire changent ce que vaut le panier remplacé : le serveur refait la case. */
	static refreshReplacement() {

		const replacement = qs('#sale-basket-replacement');

		if(replacement === null) {
			return;
		}

		const form = qs('#sale-create');
		const customers = form.qsa('[name="customers[]"]');

		if(customers.length === 0) {
			return;
		}

		let request = '/selling/sale:getBasketReplacement'
			.setArgument('structure', form.qs('[name="structure"]').value)
			.setArgument('basket', form.qs('[name="basket"]').value)
			.setArgument('deliveredAt', form.qs('[name="deliveredAt"]').value)
			.setArgument('basketReplace', replacement.qs('[name="basketReplace"]').checked ? 1 : 0);

		customers.forEach(node => request += '&customers[]='+ node.value);

		new SellingStall.Replacement()
			.url(request)
			.method('get')
			.fetch();

	}

	static getNumber(value) {
		return String(value).replace('.', ',');
	}

	static writeRow(stall, row, keypad, price) {

		const number = keypad.qs('[name^="number["]').value;
		const packaging = keypad.qs('[name^="packaging["]')?.value ?? '';
		const unit = row.dataset.unitShort;

		const unitPriceField = keypad.qs('[name^="unitPrice["]');
		const discountField = keypad.qs('[name^="unitPriceDiscount["]');
		const unitPrice = (discountField.value !== '') ? discountField.value : unitPriceField.value;

		// Dans la gamme d'une caisse, une ligne sans quantité prévue dit son prix
		let detail = (this.isRange() && unitPrice !== '') ? (Item.money(parseFloat(unitPrice)) + (unit !== '' ? ' / '+ unit : '')).replaceAll(' ', '\u00a0') : '';

		if(number !== '' && unitPrice !== '') {

			const quantity = (packaging !== '') ?
				stall.dataset.labelPackaging.replace('{number}', this.getNumber(number)).replace('{packaging}', (this.getNumber(packaging) +'\u00a0'+ unit).trim()) :
				(this.getNumber(number) +'\u00a0'+ unit).trim();

			// Le prix et son unité ne se séparent pas au retour à la ligne : au bureau, la feuille du bon est plus étroite
			// qu'un téléphone, et l'unité y partait seule sur sa ligne
			const price = (Item.money(parseFloat(unitPrice)) + (unit !== '' ? ' / '+ unit : '')).replaceAll(' ', '\u00a0');

			detail = stall.dataset.labelDetail.replace('{number}', quantity).replace('{price}', price);

		}

		row.qs('.stall-row-detail').textContent = detail;
		// Le montant de la ligne dans la base de la vente, comme le total du bon
		row.qs('.stall-row-price').textContent = (isNaN(price) || this.isRange()) ? '' : (money(price) +' '+ stall.dataset.taxes).trim();

		// Le bouton de la remise, caché quand la case est en vue, nomme l'origine d'une baisse posée : un palier ou une
		// remise saisie
		const live = this.getKeypad(row);
		const link = live.qs('[data-price-discount="link"]');
		live.qs('.selling-keypad-discount').textContent = (link.dataset.visible === '1') ? link.textContent.trim() : stall.dataset.labelDiscount;

	}

	static writeCard(card, row, keypad = null) {

		if(card === null) {
			return;
		}

		const badge = card.qs('.stall-card-number');

		if(row === null) {

			card.classList.remove('stall-card-in', 'util-tr-group-selected');
			badge.classList.add('hide');
			card.qs('.stall-card-stock', node => {
				node.classList.add('badge-neutral');
				node.classList.remove('badge-warning');
			});
			return;

		}

		const stall = this.getStall();
		keypad ??= this.getKeypad(row);
		const number = parseFloat(keypad.qs('[name^="number["]').value || 0);
		const packaging = parseFloat(keypad.qs('[name^="packaging["]')?.value || 0);
		const unit = row.dataset.unitShort;

		card.classList.toggle('stall-card-in', number !== 0);
		card.classList.toggle('util-tr-group-selected', number !== 0);

		if(number === 0) {
			badge.classList.add('hide');
		} else {
			badge.textContent = (packaging > 0) ? stall.dataset.labelColis.replace('{value}', this.getNumber(number)) : (this.getNumber(number) +'\u00a0'+ unit).trim();
			badge.classList.remove('hide');
			this.writeCardPrice(card, keypad);
		}

		// Dans la gamme d'une caisse, la ligne au bon est retenue même sans quantité prévue, à son prix
		if(this.isRange()) {
			card.classList.add('stall-card-in', 'util-tr-group-selected');
			this.writeCardPrice(card, keypad);
		}

		card.qs('.stall-card-stock', node => {
			const sold = number * (packaging > 0 ? packaging : 1);
			const over = sold > parseFloat(node.dataset.stock);
			node.classList.toggle('badge-neutral', over === false);
			node.classList.toggle('badge-warning', over);
		});

	}

	/**
	 * Le prix de l'article tel que le pavé l'applique, celui d'une ligne de la vente : la remise après l'ancien prix barré,
	 * ou le seul prix unitaire saisi.
	 */
	static writeCardPrice(card, keypad) {

		const unitPrice = parseFloat(keypad.qs('[name^="unitPrice["]').value);
		const discount = parseFloat(keypad.qs('[name^="unitPriceDiscount["]').value);

		Item.writeReadPrice(
			card.qs('.stall-card-price-item'),
			isNaN(discount) ? unitPrice : discount,
			isNaN(discount) ? null : unitPrice,
			card.dataset.priceSteps !== undefined
		);

	}

	/**
	 * La pastille du stock dans le pavé d'une ligne prend l'état de celle de sa carte : elle passe à l'alerte quand la
	 * quantité gardée dépasse le stock, au même moment.
	 */
	static writeKeypadStock(card, row) {

		const source = card?.qs(':scope > .stall-card-stock') ?? null;

		// Ouvert, le pavé a porté sa pastille dans la tête de la feuille
		const stock = row.classList.contains('util-basket-row-open') ?
			this.getSheet()?.qs('.selling-keypad-title > .stall-keypad-stock') ?? null :
			row.qs(':scope > .util-keypad > .stall-keypad-stock');

		if(source === null || stock === null) {
			return;
		}

		const over = source.classList.contains('badge-warning');
		stock.classList.toggle('badge-neutral', over === false);
		stock.classList.toggle('badge-warning', over);

	}

	static getBox() {
		return qs('#stall-search');
	}

	// Les filtres que l'étal propose, tels que `StallUi::getSuggestions()` les a rendus, chacun avec le nombre de produits
	// de sa catégorie sur tout le catalogue
	// Un étal d'un seul produit n'a pas de recherche (`StallUi::get()`) : ni filtre ni suggestion
	static getSuggestions() {
		return JSON.parse(this.getBox()?.dataset.suggestions ?? '[]');
	}

	/**
	 * Les filtres posés, par genre, d'après la valeur de leur jeton : `{sold: '30', composed: 'composed',
	 * category: '12', catalog: '89'}`. Une famille ne porte qu'un jeton.
	 */
	static getFilters() {

		const filters = {};

		if(this.getBox() === null) {
			return filters;
		}

		UtilOmnibox.getTokens(this.getBox()).forEach(token => {
			const [kind, value] = token.value.split(':');
			filters[kind] = value ?? kind;
		});

		return filters;

	}

	/**
	 * Chaque catégorie de la liste dit le nombre de produits que laissent les autres filtres, et celle qu'ils vident en
	 * part : l'omnibox n'a pas de ligne qui ne se choisit pas. Une seule catégorie restante ne filtrerait rien et part
	 * aussi, comme au rendu (`StallUi::getSuggestions()`). La liste ouverte se refait sur ces nombres.
	 */
	static writeSuggestions(box, counts) {

		const categories = Object.keys(counts).filter(category => counts[category] > 0).length;

		const suggestions = this.getSuggestions()
			.filter(one => one.value.startsWith('category:') === false || (categories > 1 && (counts[one.value.slice(9)] ?? 0) > 0))
			.map(one => one.value.startsWith('category:') ? {...one, detail: String(counts[one.value.slice(9)])} : one);

		UtilOmnibox.setSuggestions(box, suggestions);

		if(box.qs('.util-omnibox-list.is-open') !== null) {
			UtilOmnibox.render(box);
		}

	}

	static getWords() {
		return qs('#stall-search .util-omnibox-input').value;
	}

	/**
	 * Sous le jeton des dernières compositions, ses cartes et celles du bon passent dans un seul tableau, de l'espèce
	 * la plus composée à la moins composée, puis par nom ; hors du jeton, chacune revient à son rang dans sa catégorie.
	 */
	static arrange(stall, composed) {

		const grid = stall.qs('#stall-composed > .stall-lines');

		if(grid === null) {
			return;
		}

		stall.qsa('.stall-card', card => {

			const wanted = composed && (card.dataset.composed !== undefined || this.getRow(card.dataset.product) !== null);

			if(wanted && card.parentElement !== grid) {
				grid.append(card);
			} else if(wanted === false && card.parentElement === grid) {
				const home = stall.qs('.stall-category[data-category="'+ card.dataset.category +'"] > .stall-lines');
				const next = [...home.children].find(node => parseInt(node.dataset.rank) > parseInt(card.dataset.rank)) ?? null;
				home.insertBefore(card, next);
			}

		});

		// Seules les cartes se trient : la tête de la grille reste en premier, où elle colle (retour du 2026-12-06)
		[...grid.qsa(':scope > .stall-card')]
			.sort((a, b) => (parseInt(b.dataset.composed ?? 0) - parseInt(a.dataset.composed ?? 0)) || a.dataset.name.localeCompare(b.dataset.name))
			.forEach(card => grid.append(card));

	}

	/**
	 * Le filtre des dernières compositions suit les cases de retour qu'une autre date refait
	 * (`SellingComposition.refreshDate()`) : il prend leur nouveau compte, ou quitte la liste et la recherche quand
	 * aucun produit n'y entre plus. Il reste en tête de la liste, comme au chargement (`StallUi::getSuggestions()`).
	 */
	static setComposed(suggestion) {

		const box = this.getBox();
		const token = box.qs('.util-omnibox-token[data-value="composed"]');

		const suggestions = JSON.parse(box.dataset.suggestions ?? '[]').filter(one => one.value !== 'composed');

		if(suggestion !== null) {
			suggestions.unshift(suggestion);
		}

		box.dataset.suggestions = JSON.stringify(suggestions);
		delete box.omniboxSuggestions;

		if(token === null) {
			return;
		}

		if(suggestion === null) {
			UtilOmnibox.removeToken(token);
		} else {
			token.dataset.label = suggestion.label;
			token.qs('.util-omnibox-token-label').textContent = suggestion.label;
		}

	}

	/**
	 * Le mot tapé cherche dans ce que les jetons gardent, et un jeton posé filtre dans la recherche : aucun ne retire
	 * l'autre.
	 */
	static search() {

		const stall = this.getStall();
		const box = this.getBox();

		const words = this.getWords().toFqn().split('-').filter(word => word !== '');
		const filters = this.getFilters();
		const soldWindow = (filters.sold !== undefined) ? parseInt(filters.sold) : null;
		const composed = (filters.composed !== undefined);
		const category = filters.category ?? null;
		const searchCatalog = filters.catalog ?? null;

		const hasNewCatalog = (searchCatalog !== this.catalog);
		this.catalog = searchCatalog;

		// Une composition neuve garde le catalogue de son jeton, et plus aucun quand le jeton part (relecture du 2026-12-06)
		const catalogField = box?.closest('form')?.qs('[name="catalogs[]"]') ?? null;

		if(catalogField !== null) {

			catalogField.disabled = (searchCatalog === null);
			catalogField.value = searchCatalog ?? catalogField.value;

			// Les liens de « Repartir de » reportent le même catalogue, comme ils reportent la date (`composition.js`)
			qsa('[data-composition-restart] a[href]', link => link.setAttribute('href', (searchCatalog === null) ?
				link.getAttribute('href').removeArgument('catalog') :
				link.getAttribute('href').setArgument('catalog', searchCatalog)));

		}

		const offers = (searchCatalog !== null) ? (Item.searchCatalogsPrices[searchCatalog] ?? {}) : null;

		this.arrange(stall, composed);

		let visible = 0;
		let groups = 0;
		// Les produits de chaque catégorie que laissent les autres filtres
		const counts = {};

		stall.qsa('.stall-category', group => {

			let groupVisible = 0;

			group.qsa('.stall-card', card => {

				const soldDays = (card.dataset.soldDays !== undefined) ? parseInt(card.dataset.soldDays) : null;
				const text = card.dataset.name +'-'+ (card.dataset.search ?? '');

				// Le jeton des dernières compositions ne cache pas la carte d'un produit qui a sa ligne au bon
				const kept = (
					(soldWindow !== null && (soldDays === null || soldDays >= soldWindow)) ||
					(composed && card.dataset.composed === undefined && this.getRow(card.dataset.product) === null) ||
					(offers !== null && offers[card.dataset.product] === undefined) ||
					(words.length > 0 && words.every(word => text.includes(word)) === false)
				) === false;

				if(kept) {
					counts[card.dataset.category] = (counts[card.dataset.category] ?? 0) + 1;
				}

				const hide = (kept === false || (category !== null && card.dataset.category !== category));

				card.classList.toggle('hide', hide);

				if(hide === false) {
					groupVisible++;
				}

				if(hasNewCatalog) {
					Item.writeCatalogPrice(card, searchCatalog, () => this.buildField(card, '[name^="unitPrice["]'));
				}

			});

			group.classList.toggle('hide', groupVisible === 0);
			visible += groupVisible;

			if(groupVisible > 0) {
				groups++;
			}

		});

		// Une seule catégorie en vue n'a pas besoin de son titre, que son jeton ou ses cartes disent déjà
		stall.qsa('.stall-category > h4', title => title.classList.toggle('hide', groups === 1));

		this.writeSuggestions(box, counts);

		// Sans produit en vue, le vide le dit seul
		box.qs('.util-omnibox-count').textContent = (visible === 0) ? '' : ((visible > 1) ? stall.dataset.labelProducts : stall.dataset.labelProduct).replace('{value}', visible);
		qs('#stall-empty').classList.toggle('hide', visible > 0);

	}
}

/**
 * Deux demandes d'un même aperçu lancées coup sur coup peuvent répondre dans le désordre : seule la réponse de la
 * dernière s'affiche, sinon l'écran annoncerait ce que valait une saisie déjà remplacée. Chaque aperçu en hérite
 * avec son propre compteur `last`.
 */
SellingStall.Latest = class extends Ajax.Query {

	constructor() {

		super();

		this.sequence = ++this.constructor.last;

	}

	renderOk(json) {

		if(this.sequence !== this.constructor.last) {
			return Promise.resolve([]);
		}

		return super.renderOk(json);

	}

};

/** La case du panier remplacé, qu'une date puis un client changés aussitôt refont deux fois. */
SellingStall.Replacement = class extends SellingStall.Latest {

	static last = 0;

};

// Le mot tapé filtre l'étal à chaque frappe, et chaque jeton posé ou retiré, croix du bout comprise, par l'événement
// omnibox. Échap ne vide que le mot, par `SellingStall.closeEscape()`
document.delegateEventListener('input', '#stall-search .util-omnibox-input', () => SellingStall.search());
document.delegateEventListener('omnibox', '#stall-search', () => SellingStall.search());

// Entrée sans ligne visée ne pose aucun filtre : le mot tapé cherche des produits, et la première ligne de la liste
// viderait le champ en posant son jeton. Aucune ligne n'est donc marquée comme celle qu'Entrée prendrait.
document.delegateEventListener('omniboxenter', '#stall-search', e => e.preventDefault());
document.delegateEventListener('omniboxdefault', '#stall-search', e => e.preventDefault());

document.delegateEventListener('change', '#panel-sale-create [name="deliveredAt"]', () => SellingStall.refreshReplacement());
document.delegateEventListener('autocompleteSelect', '#sale-create', () => SellingStall.refreshReplacement());
document.delegateEventListener('autocompleteUpdate', '#sale-create', () => SellingStall.refreshReplacement());

// Une navigation complète lève le blocage du défilement que la feuille a pu laisser
document.addEventListener('navigation.wakeup', () => document.body.classList.remove('util-sheet-open'));

// Un envoi atteint au clavier pendant que la feuille est ouverte part avec ce que le bon montre : le pavé rend d'abord
// les valeurs d'avant, comme Échap. Sur window à la capture, avant l'écouteur des formulaires Ajax, posé sur document à
// la capture, qui arrête l'événement.
window.addEventListener('submit', e => {
	if(SellingStall.getOpenRow() !== null && e.target.contains(SellingStall.getStall())) {
		SellingStall.close();
	}
}, true);
Lime.Escape.register(() => SellingStall.closeEscape());
