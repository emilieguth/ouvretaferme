<?php
namespace selling;

/**
 * Ce que la vente dit au champ de saisie : ses clients, ses produits, sa confirmation et sa pastille. La
 * liste pose ses libellés et ses détails en `textContent`, la pastille (`getSuccess()`, `getCancelled()`,
 * `getToastDetail()`) en `innerHTML` : ce que la structure a nommé y est encodé ici. Dans la liste, étroite,
 * une espace insécable garde un nombre avec son unité, et le point médian avec ce qui le précède.
 */
class SaleIntentionUi extends \entry\IntentionUi {

	public static function getLabel(): string {
		return s("Vente");
	}

	public static function getVignette(): ?array {
		return ['label' => self::getLabel(), 'icon' => 'basket3'];
	}

	public static function getKnownKind(): ?string {
		return 'customer';
	}

	public static function getChips(): array {
		return [self::getDiscountGroup(), self::getDateGroup(), self::getStatusGroup()];
	}

	private static function getDiscountGroup(): string {
		return s("Remise");
	}

	private static function getDateGroup(): string {
		return s("Date");
	}

	private static function getStatusGroup(): string {
		return s("État");
	}

	/**
	 * Les clients tant que l'objet manque, ou le lien pour en créer un s'il n'y en a aucun, puis les produits
	 * tant que la dernière ligne n'en a pas. La ligne tapée attend d'être validée en tête de liste, au-dessus des
	 * articles validés, et les produits suivants ne viennent qu'après elle (piste C de HN-B36). Une fois validée, le
	 * bouton écrit la vente d'un geste (`getWriteResult()`), et la remise, le jour et l'état se règlent en puces
	 * sous les produits suivants, avant d'écrire (`getSettingsResults()`, HN-B113).
	 */
	public static function getResults(\structure\Structure $eStructure, array $reading, \Collection $cElement, \Collection $cAction): array {

		$results = [];

		if($reading['object']->empty()) {

			if($cElement->empty() and $reading['pending'] === NULL) {
				return [
					[
						'group' => self::getObjectPlaceholder(),
						'label' => s("Vous n'avez encore aucun client."),
						'notice' => TRUE,
					],
					self::getCustomerCreate($eStructure, self::getObjectPlaceholder()),
				];
			}

			$partial = self::getPartial($cElement);

			foreach($cElement as $eCustomer) {

				$results[] = [
					'group' => self::getObjectPlaceholder(),
					'label' => $eCustomer['name'],
					'value' => 'object:'.$eCustomer['id'],
					'detail' => CustomerUi::getType($eCustomer),
				] + $partial;

			}

			return $results;

		}

		$line = ($reading['lines'] === []) ? NULL : $reading['lines'][array_key_last($reading['lines'])];

		if($line !== NULL and $line['eProduct']->empty()) {
			return self::getProductResults($line, self::getProductPlaceholder());
		}

		if($line !== NULL and $line['eItem']->empty()) {
			return self::getAwaitingResults($reading['lines']);
		}

		if($reading['outcome'] === \entry\EntryLib::WRITE) {

			$items = $reading['confirmation']['items'];
			$position = array_key_last($items);
			$current = ($items[$position]['validated'] === FALSE);

			// Un article sans jeton ne se rouvre pas par sa position : `line:` le validerait pour le rendre aussitôt au
			// champ. Le toucher le valide (`getCurrentResult()`).
			if($current) {
				$results[] = self::getCurrentResult($reading['confirmation']['eSale'], $items[$position]);
				$results[] = self::getRemoveResult($line['eProduct']);
			}

			foreach($items as $position => $item) {

				if($item['validated']) {
					$results[] = self::getValidatedResult($reading['confirmation']['eSale'], $item, 'line:'.$position);
				}

			}

			if($current === FALSE) {
				$results[] = self::getWriteResult($reading);
				$results = array_merge($results, self::getProductResults($line, s("Produit suivant")), self::getSettingsResults($reading));
			}

		}

		return $results;

	}

	/**
	 * Le produit nommé qui attend sa quantité : la liste reste ouverte sur lui, avec son prix pour ce client, au
	 * dessin de la ligne en cours dont la quantité manque encore, et les articles validés le suivent. Aucune ligne ne
	 * se choisit : Entrée, qui prend la première, laisse le produit attendre, et rouvrir un article validé ôterait du
	 * champ le produit tapé, qui n'a pas encore de jeton (`EntryField.pick()`).
	 */
	private static function getAwaitingResults(array $lines): array {

		$positionLast = array_key_last($lines);
		$line = $lines[$positionLast];

		$result = [
			'group' => self::getCurrentGroup(),
			'label' => $line['eProduct']['nameEntry'],
			'value' => 'awaiting',
			'detail' => self::getPrice($line['eSale'], $line['eProduct']['item']),
		];

		$icon = self::getPlantIcon($line['eProduct']['plant']);

		if($icon !== NULL) {
			$result['icon'] = $icon;
		}

		$results = [$result];

		foreach($lines as $position => $lineValidated) {

			if($position !== $positionLast) {
				$results[] = self::getValidatedResult($line['eSale'], $lineValidated, 'awaiting');
			}

		}

		return $results;

	}

	private static function getCurrentGroup(): string {
		return s("Article en cours");
	}

	/**
	 * Un article validé de « Cette vente », que le ticket reprend quand il est affiché (`receipt`, `getReceipt()`).
	 */
	private static function getValidatedResult(Sale $eSale, array $item, string $value): array {
		return self::getItemResult($eSale, $item, s("Cette vente"), $value) + ['done' => TRUE, 'uncapped' => TRUE, 'receipt' => TRUE];
	}

	// Un jour refusé (`getDateRefusal()`) arrête la lecture avant les articles (`EntryLib::readText()`) : le ticket
	// n'est pas relu, et le jour ne change pas ce qui est validé. Sans client, la vente du ticket n'est plus celle
	// de la phrase. Les autres refus le relisent ou changent la vente.
	public static function keepsReceipt(array $reading): bool {
		return (
			$reading['object']->notEmpty() and
			$reading['receipt'] === NULL and
			$reading['refusal'] !== NULL and
			in_array($reading['refusal']['reason'], ['future', 'past'], TRUE)
		);
	}

	/**
	 * Le ticket de la vente : le client et le jour en tête, les articles validés, chacun avec sa quantité, son prix
	 * unitaire, « Pas de remise » s'il n'en reçoit pas, et son montant avant la remise, puis la remise et les totaux
	 * (`getTotals()`). Il se remplit dès que le client est connu. Tant que la vente attend sa validation, un article
	 * s'y choisit comme dans « Cette vente », pour le rendre au champ ; en attendant une quantité, il n'est que lu,
	 * comme la liste le fait alors (`getAwaitingResults()`).
	 * `data-entry-receipt` porte ce qui distingue une ligne d'une autre, produit et quantité, pour que le champ
	 * allume celle qui vient d'arriver (`EntryField.setReceipt()`).
	 */
	public static function getReceipt(array $reading): ?string {

		if($reading['receipt'] === NULL) {
			return NULL;
		}

		$writing = ($reading['outcome'] === \entry\EntryLib::WRITE);

		['eSale' => $eSale, 'items' => $items] = $reading['receipt'];

		$day = \entry\DateComplementUi::getDay($reading['date']);

		// Au plein écran du téléphone, le ticket ne reste pas en vue : il s'ouvre dans la feuille du panier, par le bouton
		// rangé à gauche de celui qui écrit la vente (`EntryField.placeReceipt()`), comme le bon de l'étal par le pied de
		// son panneau (`StallUi::getTicketOpener()`). Le montant est déjà dans « Valider la vente », le bouton ne dit que
		// le nombre d'articles, comme le pied d'une composition. Ailleurs, le ticket reste à côté de la liste, sans eux.
		$h = '';

		if($items !== []) {
			$h .= '<a class="btn btn-outline-primary btn-lg entry-receipt-opener">'.p("{value} article", "{value} articles", count($items)).'</a>';
		}

		$h .= '<div class="util-sheet" id="entry-receipt-sheet" hidden>';
			$h .= '<div class="util-sheet-scrim"></div>';
			$h .= '<div class="util-sheet-panel" tabindex="-1">';
				$h .= '<div class="util-sheet-grab"></div>';
				$h .= '<div class="util-sheet-head">';
					$h .= '<h3>'.s("Panier").'</h3>';
					$h .= '<a class="util-sheet-close">'.\Asset::icon('x-lg').'</a>';
				$h .= '</div>';
				$h .= '<div class="util-sheet-body util-sheet-body-inset"></div>';
			$h .= '</div>';
		$h .= '</div>';

		$h .= '<div class="entry-receipt-ticket">';

		$h .= \main\DesignUi::getBasketHead(encode($reading['object']['name']), \Asset::icon('receipt'), ($day === NULL) ? s("Aujourd'hui") : encode(ucfirst($day)));

		foreach($items as $position => ['eItem' => $eItem, 'quantity' => $quantity]) {

			$icon = self::getPlantIcon($eItem['product']['plant']);

			$sub = encode(self::getQuantity($quantity, $eItem['product']['unit'])."\u{a0}· ".self::getPrice($eSale, $eItem, withPackaging: FALSE, withTaxes: FALSE));

			// Comme sur la vente (`ItemUi`), l'article que la remise ne touche pas le dit, faute de quoi la remise du
			// ticket semblerait mal comptée.
			if($eSale['discountPercent'] > 0 and $eItem->isInDiscountBase() === FALSE) {
				$sub .= "\u{a0}· ".s("Pas de remise");
			}

			$h .= \main\DesignUi::getBasketRow(
				encode($eItem['product']['nameEntry']),
				self::getAmount($eSale, $eItem['price']),
				icon: ($icon === NULL) ? '' : '<svg><use href="'.$icon.'"/></svg>',
				sub: $sub,
				link: $writing,
				attributes: [
					'data-entry-receipt' => $eItem['product']['id'].':'.$quantity,
					'data-entry-line' => $writing ? $position : NULL,
				]
			);

		}

		if($items !== []) {
			$h .= self::getTotals($reading['receipt']);
		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les totaux du ticket, comme la vente les écrit (`SaleLib::fillTotals()`) : la remise en pourcentage et en euros,
	 * puis, pour une vente hors taxes, le total HT, la TVA taux par taux et le total TTC, et pour une vente taxes
	 * comprises, le total TTC dont la TVA. Une vente sans TVA n'a que son total.
	 */
	private static function getTotals(array $receipt): string {

		['eSale' => $eSale, 'amount' => $amount, 'vatByRate' => $vatByRate, 'discount' => $discount] = $receipt;

		$h = '';

		if($eSale['discountPercent'] > 0) {
			$h .= self::getTotalRow(self::getDiscountGroup(), s("{percent} % soit {amount}", ['percent' => $eSale['discountPercent'], 'amount' => \util\TextUi::money(-1 * $discount)]));
		}

		if($eSale['hasVat'] === FALSE) {
			$h .= self::getTotalRow(s("Total"), \util\TextUi::money($amount), TRUE);
		} else if($eSale['taxes'] === Sale::EXCLUDING) {

			$h .= self::getTotalRow(s("Total HT"), \util\TextUi::money($amount), TRUE);

			foreach($vatByRate as ['vatRate' => $vatRate, 'vat' => $vat]) {
				$h .= self::getTotalRow(s("TVA {value} %", \util\TextUi::number($vatRate, NULL)), \util\TextUi::money($vat));
			}

			$h .= self::getTotalRow(s("Total TTC"), \util\TextUi::money(round(array_sum(array_column($vatByRate, 'amountIncludingVat')), 2)));

		} else {
			$h .= self::getTotalRow(s("Total TTC"), \util\TextUi::money($amount), TRUE);
			$h .= self::getTotalRow(s("dont TVA"), \util\TextUi::money(round(array_sum(array_column($vatByRate, 'vat')), 2)));
		}

		return \main\DesignUi::getBasketTotals($h, 'entry-receipt-totals');

	}

	private static function getTotalRow(string $label, string $value, bool $total = FALSE): string {

		// Le grand montant est celui du ticket, au plein écran du téléphone, pas une variante de la ligne
		return $total ?
			\main\DesignUi::getBasketRow($label, '<span class="entry-receipt-amount">'.$value.'</span>', total: TRUE) :
			\main\DesignUi::getBasketRow($label, $value, tone: 'muted');

	}

	/**
	 * Le pavé de l'article en cours, celui de l'étal (`KeypadUi::getWrite()`) : au téléphone à la place du clavier du
	 * système, sous le produit, qui le rend ; au bureau sous la ligne « Article en cours », ses touches au toucher seul
	 * (`EntryField.setPad()`, entry.css). Vendu est la quantité de la phrase, que le pavé y réécrit avec son mot, le
	 * colis quand la case Colisage est là, l'unité du produit sinon ou quand elle s'appelle elle-même « colis »
	 * (`data-entry-pad-packaging` vide, `getLineLabel()`) ; les autres cases partent avec la phrase
	 * (`SaleIntentionLib::readKeypad()`). `data-entry-pad` dit `awaiting` sans quantité, ce qui l'ouvre au téléphone,
	 * `quantity` avec. Le refus d'une case se dit sous elle, par la chaîne d'erreur des formulaires
	 * (`Lime.Alert.showErrors()`) ; un refus qui ne tient à aucune case se lit dans la liste, que le pavé laisse voir.
	 */
	public static function getPad(array $reading): ?string {

		$line = ($reading['lines'] === []) ? NULL : $reading['lines'][array_key_last($reading['lines'])];

		if($line === NULL or $line['eProduct']->empty() or $line['eItemShown']->empty()) {
			return NULL;
		}

		if($line['eItem']->notEmpty()) {

			if($reading['outcome'] !== \entry\EntryLib::WRITE) {
				return NULL;
			}

			$items = $reading['confirmation']['items'];

			if($items[array_key_last($items)]['validated']) {
				return NULL;
			}

		}

		$position = array_key_last($reading['lines']);

		$property = match($reading['refusal']['reason'] ?? NULL) {
			NULL => NULL,
			'quantity', 'packagingWhole', 'whole', 'packaging' => 'number',
			'priceBounds' => 'price',
			'keypad' => $reading['refusal']['property'],
			default => FALSE,
		};

		if($property === FALSE) {
			return NULL;
		}

		$eSale = $line['eSale'];
		$eProduct = $line['eProduct'];
		$eItem = $line['eItemShown'];

		$errors = ($property === NULL) ? [] : [[$property, \entry\EntryUi::getRefusal($reading), $property.'['.$position.']']];

		$icon = self::getPlantIcon($eProduct['plant']);

		$h = '<div class="entry-pad" data-entry-pad="'.(($line['quantity'] === NULL) ? 'awaiting' : 'quantity').'" data-entry-pad-line="'.$eProduct['id'].'" data-entry-pad-position="'.$position.'" '.attr('data-entry-pad-packaging', $line['unitPackaging'] ? '' : self::getPackagingWord()).' '.attr('data-entry-pad-unit', self::getUnitWord($eProduct['unit'], $line['quantity'], short: TRUE) ?? '').' '.attr('data-entry-pad-errors', json_encode($errors)).'>';

			$h .= '<a class="entry-pad-product" data-entry-pad-keyboard>';
				$h .= ($icon === NULL) ? '' : '<svg><use href="'.$icon.'"/></svg>';
				$h .= '<span><b>'.encode($eProduct['nameEntry']).'</b></span>';
				$h .= \Asset::icon('keyboard');
			$h .= '</a>';

			$h .= '<div '.attrs(new KeypadUi()->getWriteAttributes($eSale, $eItem)).'>';
				$h .= new KeypadUi()->getWrite(new \util\FormUi(), $eSale, $eItem, $position, 'SellingEntryKeypad', showDiscountLink: TRUE);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un article de la vente : sa quantité et son montant avant la remise, comme au ticket
	 * (`SaleIntentionLib::fillAmounts()`), sans le prix unitaire, que le ticket redit. La quantité et le montant sont
	 * ce qui se vérifie avant de valider : ils vont à droite, devant la coche ou le bouton, un corps au-dessus du nom
	 * (`entry.css`). `$item` est une ligne de la lecture ou un article de la confirmation, qui portent tous deux
	 * l'article, sa quantité et son montant.
	 */
	private static function getItemResult(Sale $eSale, array $item, string $group, string $value): array {

		['eItem' => $eItem, 'quantity' => $quantity, 'amount' => $amount] = $item;

		$result = [
			'group' => $group,
			'label' => $eItem['product']['nameEntry'],
			'value' => $value,
			'detail' => self::getQuantity($quantity, $eItem['product']['unit'])."\u{a0}· ".self::getAmount($eSale, $amount),
		];

		$icon = self::getPlantIcon($eItem['product']['plant']);

		if($icon !== NULL) {
			$result['icon'] = $icon;
		}

		return $result;

	}

	/**
	 * L'article en cours se valide sur sa ligne, au bout de la quantité et du montant qu'on vérifie, et Entrée avec
	 * lui (décidé le 2026-11-06). Le grand bouton ne revient qu'avec l'article validé : la vente part avec l'article
	 * en cours, et l'écrire pendant qu'il se tape prendrait une quantité à moitié tapée (décidé le 2026-11-03).
	 */
	private static function getCurrentResult(Sale $eSale, array $item): array {

		// Le prix, le colis, la quantité et le montant sont dans les cases du pavé, sous la ligne (`getPad()`)
		$result = self::getItemResult($eSale, $item, self::getCurrentGroup(), 'validate');
		unset($result['detail']);

		return $result + [
			'action' => s("Valider l'article"),
			'cursor' => TRUE,
		];

	}

	/**
	 * L'article rouvert se retire sous sa ligne (`EntryField.pick()`), quand le champ ne montre plus la croix de son jeton
	 * (`retyped`, `EntryUi::getResults()`). Il porte la valeur du jeton de la ligne (`getLines()`) : la saisie qui lit
	 * un autre produit à sa place n'a pas d'article rouvert à retirer.
	 */
	private static function getRemoveResult(\product\Product $eProduct): array {

		return [
			'group' => self::getCurrentGroup(),
			'label' => s("Retirer l'article"),
			'value' => 'remove',
			'vignette' => \Asset::icon('trash'),
			'retyped' => $eProduct['id'],
		];

	}

	/**
	 * Ce qui se règle avant d'écrire la vente, en puces sous les produits suivants : la remise, le jour et l'état. Le
	 * prix et le colis ne s'y règlent pas : ils sont ceux du formulaire « Nouvelle vente », que la vente écrite garde
	 * corrigibles.
	 * La remise suit les articles, dont elle change les montants : au téléphone, où la liste se lit au-dessus du
	 * ticket, elle reste ainsi en vue avant le jour et l'état (décidé le 2026-11-03).
	 */
	private static function getSettingsResults(array $reading): array {

		$confirmation = $reading['confirmation'];
		$eSale = $confirmation['eSale'];

		$results = [];

		foreach(self::getDiscounts($eSale) as $discount) {

			$results[] = [
				'group' => self::getDiscountGroup(),
				'label' => ($discount === 0) ? s("Aucune") : s("{value} %", $discount),
				'value' => 'discount:'.$discount,
				'selected' => ($eSale['discountPercent'] === $discount),
			];

		}

		$results = array_merge($results, \entry\DateComplementUi::getResults(self::getDateGroup(), $confirmation['date']));

		foreach(SaleIntentionLib::STATUSES as $status) {

			$results[] = [
				'group' => self::getStatusGroup(),
				'label' => SaleUi::p('preparationStatus')->values[$status],
				'value' => 'status:'.$status,
				'selected' => ($confirmation['status'] === $status),
			];

		}

		return $results;

	}

	/**
	 * Les remises que les puces proposent, avec celle du client, qui doit se reprendre après une autre, et celle
	 * que la vente porte, qui doit se voir retenue.
	 */
	private static function getDiscounts(Sale $eSale): array {

		$discounts = array_unique([...SaleIntentionLib::DISCOUNTS, $eSale['customer']['discount'], $eSale['discountPercent']]);
		sort($discounts);

		return $discounts;

	}

	private static function getProductResults(array $line, string $group): array {

		$results = [];
		$partial = self::getPartial($line['cProduct']);

		foreach($line['cProduct'] as $eProduct) {

			$result = [
				'group' => $group,
				'label' => $eProduct['nameEntry'],
				'value' => 'object:'.$eProduct['id'],
				'detail' => self::getPrice($line['eSale'], $eProduct['item']),
			] + $partial;

			// La quantité tapée avant le produit se lit déjà sur chacun, comme la ligne en cours (HN-B43).
			if($line['items'] !== [] and $line['items'][$eProduct['id']]['eItem']->notEmpty()) {
				['quantity' => $quantity, 'amount' => $amount] = $line['items'][$eProduct['id']];
				$result['sub'] = encode(self::getQuantity($quantity, $eProduct['unit'])."\u{a0}· ".self::getAmount($line['eSale'], $amount));
			}

			$icon = self::getPlantIcon($eProduct['plant']);

			if($icon !== NULL) {
				$result['icon'] = $icon;
			}

			$results[] = $result;

		}

		return $results;

	}

	/**
	 * Les produits que le champ vide trouve, sans prix : le client, qui le fixe, se choisit ensuite. Le produit attend
	 * sous son jeton (`held`) d'avoir un client pour devenir la ligne de la vente (`EntryField.pick()`).
	 */
	public static function getSearchedLineResults(\Collection $cElement): array {

		$results = [];

		foreach($cElement as $eProduct) {

			$result = [
				'group' => self::getLabel(),
				'label' => $eProduct['name'],
				'value' => 'held:'.$eProduct['id'],
				'detail' => s("choisir ensuite le client"),
			];

			$icon = self::getPlantIcon($eProduct['plant']);

			if($icon !== NULL) {
				$result['icon'] = $icon;
			}

			$results[] = $result;

		}

		return $results;

	}

	public static function getAwaitedStep(): string {
		return 'quantity';
	}

	// L'import d'une vente faite ailleurs, en tête de la liste, en plus du bouton de l'en-tête des ventes : la
	// ligne mène où mène le bouton, au dépôt, où le téléphone propose aussi de prendre la photo, ou sans l'offre à la
	// page des ventes à importer, sans ami de l'offre à côté du cachet, qui suffit (décidé le 2026-11-16). L'icône du
	// dépôt vit dans la seconde ligne, jamais dans `icon` ou `vignette`, qui feraient réserver une colonne vide à toutes
	// les lignes de la liste. Seul le dépôt reçoit un fichier glissé
	// (`drop`) : la page sans l'offre n'a pas où le remettre (décidé le 2026-11-15).
	public static function getAttach(\structure\Structure $eStructure, string $attach): array {

		$result = [
			'group' => self::getLabel(),
			'label' => s("Importer une vente depuis un fichier"),
			'stamp' => s("Bêta"),
			'value' => 'attach',
		];

		return match($attach) {
			SaleIntentionLib::ATTACH_DEPOSIT => $result + ['url' => \structure\StructureUi::urlConnected('/external/document:create', $eStructure), 'drop' => TRUE, 'sub' => \Asset::icon('cloud-upload').' '.s("Photos, PDF ou feuille AmapJ (.xls)")],
			SaleIntentionLib::ATTACH_PREVIEW => $result + ['url' => \external\DocumentUi::urlWaiting($eStructure), 'sub' => s("Photos, PDF ou feuille AmapJ (.xls)")],
		};

	}

	// Le document importé nomme lui-même son client : la ligne se propose tant que la phrase n'en a pas. Une frappe
	// cherche un client, et la liste ne propose alors que ce qu'elle trouve.
	public static function hasAttach(array $reading): bool {
		return ($reading['object']->empty() and $reading['pending'] === NULL);
	}

	public static function getPlaceholder(array $reading, string $step): string {

		if($step === 'object') {
			return self::getObjectPlaceholder();
		}

		$line = ($reading['lines'] === []) ? NULL : $reading['lines'][array_key_last($reading['lines'])];

		// Une ligne complète attend le produit suivant, pas sa quantité.
		if($line === NULL or $line['eProduct']->empty() or $line['eItem']->notEmpty()) {
			return self::getProductPlaceholder();
		}

		$eProduct = $line['eProduct'];

		if($line['packaged']) {
			$name = self::getPackagingWord();
		} else {
			$name = ($eProduct['unit']->empty()) ? $eProduct['nameEntry'] : $eProduct['unit']['plural'];
		}

		return s("Combien {value} ?", self::of($name, lower: FALSE));

	}

	public static function getObjectPlaceholder(): string {
		return s("Quel client ?");
	}

	public static function getProductPlaceholder(): string {
		return s("Quel produit ?");
	}

	public static function getRefusal(array $reading): ?string {

		$refusal = $reading['refusal'];

		return match($refusal['reason']) {
			'object' => s("Aucun client ne s'appelle « {value} ». Une vente nomme son client avant ses articles.", $refusal['value']),
			'inactive' => s("La fiche client de {value} est désactivée.", $refusal['object']['name']),
			'homonym' => s("Plusieurs clients s'appellent {value}. Renommez l'un d'eux pour lui vendre d'ici.", $refusal['object']['name']),
			'configuration' => s("Votre structure doit être configurée avant de vendre."),
			'product' => ($refusal['value'] === NULL) ? s("Aucun produit n'est proposé à ce client.") : s("Aucun produit proposé à ce client ne s'appelle « {value} ».", $refusal['value']),
			'productUnit' => s("Aucun produit proposé à ce client ne se compte {value}.", \entry\UnitComplementUi::getCountedIn($refusal['unit'])),
			'productPackaging' => s("Aucun produit ne se vend au colis à {value}.", $reading['object']['name']),
			'productHomonym' => s("Plusieurs produits s'appellent {value}. Renommez l'un d'eux pour le vendre d'ici.", $refusal['product']['nameEntry']),
			'price' => s("{value} n'a pas de prix pour ce client.", $refusal['product']['nameEntry']),
			'unit' => ($refusal['product']['unit']->empty()) ?
				s("{value} se vend sans unité.", $refusal['product']['nameEntry']) :
				s("{product} se compte en {unit}.", ['product' => $refusal['product']['nameEntry'], 'unit' => $refusal['product']['unit']['plural']]),
			'whole' => s("{value} se vend par nombre entier.", $refusal['product']['nameEntry']),
			'quantity' => s("Indiquez une quantité supérieure à zéro."),
			'quantityMissing' => s("Indiquez la quantité {value}.", self::of($refusal['product']['nameEntry'], lower: FALSE)),
			'packaging' => s("{product} se vend par colis de {packaging}.", ['product' => $refusal['product']['nameEntry'], 'packaging' => self::getQuantity($refusal['packaging'], $refusal['product']['unit'])]),
			'packagingNone' => s("{product} ne se vend pas au colis à {customer}.", ['product' => $refusal['product']['nameEntry'], 'customer' => $reading['object']['name']]),
			'packagingWhole' => s("Indiquez un nombre entier de colis."),
			'priceBounds' => s("Ce montant dépasse ce qu'une vente peut enregistrer."),
			'keypad' => self::getKeypadRefusal($refusal),
			'lines' => s("Une vente se saisit ici en {value} articles au plus.", $refusal['max']),
			'future' => s("Une vente ne se saisit pas à l'avance."),
			'past' => s("Au-delà de {value} jours, la vente se saisit depuis la page des ventes.", $refusal['days']),
			'unclaimed' => s("Le champ ne comprend pas « {value} ».", $reading['pending']),
			default => NULL,
		};

	}

	/**
	 * Le refus d'une case du pavé, dit comme `\FailWatch::getMessage()` le dirait au formulaire de l'article. Un fail
	 * sans message, que le formulaire marque sans texte, se dit quand même sous sa case.
	 */
	private static function getKeypadRefusal(array $refusal): string {

		$message = AlertUi::getError($refusal['fail'], $refusal['arguments']);

		if(is_closure($message)) {
			$message = $message(...$refusal['arguments']);
		}

		return $message ?? s("Cette valeur n'est pas acceptée.");

	}

	/**
	 * Ce qui se corrige ailleurs : le client à créer, la configuration de la vente.
	 */
	public static function getRefusalResults(\structure\Structure $eStructure, array $reading): array {

		return match($reading['refusal']['reason']) {
			'object' => [self::getCustomerCreate($eStructure, s("À corriger"))],
			// Entrée ne choisit pas un nom proche à la place de celui tapé (`explicit`, `UtilOmnibox.enter()`).
			'product' => array_map(fn(array $result) => $result + ['explicit' => TRUE], self::getProductResults(end($reading['lines']), \entry\EntryUi::getCloseGroup())),
			'inactive' => [[
				'group' => s("À corriger"),
				'label' => s("Ouvrir la fiche de {value}", $reading['refusal']['object']['name']),
				'value' => 'customer',
				'url' => CustomerUi::url($reading['refusal']['object']),
			]],
			'configuration' => [[
				'group' => s("À corriger"),
				'label' => s("Configurer la vente"),
				'value' => 'configuration',
				'url' => self::getConfigurationUrl($eStructure),
			]],
			'quantity', 'packagingWhole', 'whole', 'packaging', 'priceBounds', 'keypad' => self::getRefusedResults(end($reading['lines'])),
			default => [],
		};

	}

	/**
	 * L'article dont une case est refusée reste sous « Article en cours », qui ne se valide pas : le pavé s'y pose et dit
	 * le refus sous sa case (`getPad()`).
	 */
	private static function getRefusedResults(array $line): array {

		if($line['eItemShown']->empty()) {
			return [];
		}

		$result = [
			'group' => self::getCurrentGroup(),
			'label' => $line['eProduct']['nameEntry'],
			'value' => 'awaiting',
		];

		$icon = self::getPlantIcon($line['eProduct']['plant']);

		if($icon !== NULL) {
			$result['icon'] = $icon;
		}

		return [$result];

	}

	/**
	 * La page qui lève ce qui manque, dans l'ordre où la vente le demande (`Sale::acceptCreate()`) : l'identité
	 * légale, puis le pays et la TVA, que la page de la TVA demande l'un après l'autre. Les mêmes adresses que
	 * les alertes `Structure::notLegal` et `Structure::notVatAccounting`.
	 */
	private static function getConfigurationUrl(\structure\Structure $eStructure): string {

		if($eStructure->isLegal() === FALSE) {
			return '/structure/structure:updateLegal?id='.$eStructure['id'];
		}

		return \structure\StructureUi::urlStructureVat($eStructure);

	}

	/**
	 * Le groupe suit ce qui précède : sous la question quand il n'y a encore aucun client, sous « À corriger »
	 * quand la vente est refusée faute de client.
	 */
	private static function getCustomerCreate(\structure\Structure $eStructure, string $group): array {

		return [
			'group' => $group,
			'label' => s("Créer un client"),
			'value' => 'customer',
			'url' => '/selling/customer:create?structure='.$eStructure['id'],
		];

	}

	public static function getObjectIcon(\Element $eElement): ?string {
		return NULL;
	}

	/**
	 * Un jeton par ligne complète, « Courgette 10 kg » (piste A de V1c).
	 */
	public static function getLines(array $reading): ?array {

		if($reading['lines'] === []) {
			return NULL;
		}

		$tokens = [];

		foreach($reading['lines'] as $line) {

			if($line['eItem']->notEmpty()) {
				$tokens[] = [
					'value' => $line['eProduct']['id'],
					'label' => self::getLineLabel($line),
					'icon' => self::getPlantIcon($line['eProduct']['plant']),
				];
			}

		}

		// La remise dite dans la phrase reste au champ quand ses lignes passent en jetons : elle vaut pour la vente.
		$rest = [...$reading['complementsNamed']['discount'], ...$reading['lines'][array_key_last($reading['lines'])]['rest']];

		return [
			'tokens' => $tokens,
			'rest' => ($rest === []) ? '' : implode(' ', $rest).' ',
		];

	}

	/**
	 * Le libellé que la lecture relit comme une ligne tapée : le nom qu'elle retrouve (`nameEntry`), la quantité
	 * à la virgule et sans espace, et l'unité quand un mot seul la dit, le seul qu'elle relise. L'unité est
	 * facultative à la lecture, sauf entre deux produits du même nom, que leurs unités départagent par un mot.
	 * Un article au colis se dit en colis, comme sa case Vendu : rouvert (`EntryField.retype()`), il revient au champ
	 * tel que le pavé le réécrirait (`EntryField.changePad()`). Sauf quand l'unité du produit s'appelle « colis »
	 * (`unitPackaging`), où le mot se relirait comme l'unité : la quantité reste alors dans l'unité.
	 */
	private static function getLineLabel(array $line): string {

		$eProduct = $line['eProduct'];
		$eItem = $line['eItem'];
		$quantity = $line['quantity'];

		if($eItem['packaging'] !== NULL and $line['unitPackaging'] === FALSE) {
			return $eProduct['nameEntry'].' '.str_replace('.', ',', (string)$eItem['number']).' '.self::getPackagingWord();
		}

		$label = $eProduct['nameEntry'].' '.str_replace('.', ',', (string)$quantity);

		$word = self::getUnitWord($eProduct['unit'], $quantity, short: TRUE);

		return ($word === NULL) ? $label : $label.' '.$word;

	}

	/**
	 * Le mot qui dit l'unité dans le champ, que la lecture relit (`SaleIntentionLib::readUnit()`) : le nom au
	 * singulier ou au pluriel, ou l'abrégé, pourvu qu'il commence par une lettre et que la lecture le garde d'un
	 * seul mot. Elle découpe les noms de l'unité comme la phrase (`EntryLib::split()`) : la ponctuation y reste
	 * collée, « p. » s'y retrouve entier, mais une espace, un chiffre suivi d'une lettre (« x150g »), une
	 * apostrophe ou un symbole y coupent le mot, que la lecture ne relirait plus. L'abrégé passe devant
	 * (`$short`) derrière un nombre, « 3 p. », et le nom devant dans une phrase qui en parle, « En colis ou en
	 * bottes ? ».
	 */
	private static function getUnitWord(\product\Unit $eUnit, ?float $quantity, bool $short = FALSE): ?string {

		if($eUnit->empty()) {
			return NULL;
		}

		$name = ($quantity !== NULL and $quantity < 2) ? $eUnit['singular'] : $eUnit['plural'];

		$names = $short ? [$eUnit['short'], $name] : [$name, $eUnit['short']];

		foreach($names as $name) {

			if($name !== NULL and preg_match('/^\p{L}[^\s\d\p{So}\p{Sk}\p{Cf}\'’‘]*$/u', $name) === 1) {
				return $name;
			}

		}

		return NULL;

	}

	/**
	 * « Valider la vente » est le mot choisi le 2026-10-30, et le total que le bouton écrit le suit, remise faite, hors
	 * taxes pour une vente qui se calcule ainsi et toutes taxes comprises sinon : le geste qui écrit dit ce qu'il
	 * écrit (HN-B113).
	 */
	public static function getWriteLabel(array $reading): string {
		return s("Valider la vente · {amount}", ['amount' => self::getTotal($reading['confirmation']['eSale'], $reading['confirmation']['amount'])]);
	}

	/**
	 * Le total de la vente, remise faite, suivi de ses taxes quand elle en compte.
	 */
	private static function getTotal(Sale $eSale, float $amount): string {

		$total = \util\TextUi::money($amount);

		return $eSale['hasVat'] ? $total."\u{a0}".SaleUi::getTaxes($eSale['taxes']) : $total;

	}

	/**
	 * « 2 articles » (CL-11), et la remise quand la vente en a une : le total est dans le bouton, qui ne s'offre
	 * qu'une fois tous les articles validés.
	 */
	public static function getWriteDetail(array $reading): string {

		$count = \util\TextUi::nonBreaking(p("{value} article", "{value} articles", count($reading['confirmation']['items'])));

		return self::getDetail($reading['confirmation']['eSale'], [$count]);

	}

	/**
	 * Le mot du colis, au singulier comme au pluriel : celui que la lecture relit, pas une traduction.
	 */
	private static function getPackagingWord(): string {
		return SaleIntentionLib::PACKAGING_WORDS[0];
	}

	/**
	 * Les morceaux d'un détail, suivis de la remise du client quand il en a une.
	 */
	private static function getDetail(Sale $eSale, array $parts): string {

		if($eSale['discountPercent'] > 0) {
			$parts[] = s("remise de {value} %", $eSale['discountPercent']);
		}

		return implode("\u{a0}· ", $parts);

	}

	public static function getWriteToast(array $reading): array {

		$items = $reading['confirmation']['items'];
		$eProduct = $items[0]['eItem']['product'];

		return [
			'package' => 'selling',
			'fqn' => 'Sale::entryCreated',
			'options' => [
				'articles' => count($items),
				'quantity' => $items[0]['quantity'],
				'product' => $eProduct,
				'customer' => $reading['object']['name'],
				'date' => $reading['confirmation']['date'],
			],
			'icon' => (count($items) > 1) ? NULL : self::getPlantIcon($eProduct['plant']),
			'detail' => self::getToastDetail($reading['eSale'], $reading['confirmation']['amount']),
		];

	}

	/**
	 * Aucune culture : l'écran du planning que la récolte rafraîchit n'a rien à relire (`entryWrite`).
	 */
	public static function getWriteEvent(\structure\Structure $eStructure, array $reading): array {

		return [
			'structure' => $eStructure['id'],
			'cultivation' => NULL,
			'sale' => $reading['eSale']['id'],
		];

	}

	public static function getCancelToast(array $cancellation): array {

		return [
			'package' => 'selling',
			'fqn' => 'Sale::entryCancelled',
			'options' => [
				'document' => $cancellation['eSale']['document'],
				'customer' => $cancellation['eSale']['customer']['name'],
			],
		];

	}

	public static function getCancelEvent(\structure\Structure $eStructure, array $cancellation): array {

		return [
			'structure' => $eStructure['id'],
			'cultivation' => NULL,
			'sale' => $cancellation['eSale']['id'],
		];

	}

	/**
	 * « Vente de 10 kg de Courgette à Sobio Mozac », titre de la pastille, et « Vente de 2 articles à Sobio
	 * Mozac » pour plusieurs, avec le jour dit quand ce n'est pas aujourd'hui. La tournure ne fait accorder aucun
	 * participe : l'unité d'un produit est un nom que la structure choisit, sans genre connu.
	 */
	public static function getSuccess(array $options): string {

		$day = \entry\DateComplementUi::getDay($options['date']);

		$values = [
			'number' => $options['articles'],
			'product' => encode(self::getProductQuantity($options['quantity'], $options['product'])),
			'customer' => encode($options['customer']),
			'day' => ($day === NULL) ? NULL : encode($day),
		];

		if($options['articles'] > 1) {
			return ($day === NULL) ?
				s("Vente de {number} articles à {customer}", $values) :
				s("Vente de {number} articles à {customer} {day}", $values);
		}

		return ($day === NULL) ?
			s("Vente de {product} à {customer}", $values) :
			s("Vente de {product} à {customer} {day}", $values);

	}

	/**
	 * « Vente n°112 de Sobio Mozac annulée. »
	 */
	public static function getCancelled(array $options): string {

		return s("Vente n°{document} de {customer} annulée.", [
			'document' => encode($options['document']),
			'customer' => encode($options['customer']),
		]);

	}

	/**
	 * Le lien vers la vente écrite, pour la compléter ou l'encaisser.
	 */
	/**
	 * Le total que l'écriture a compté, relu au moment où elle s'est faite : une remise changée depuis la lecture
	 * qu'affichait le bouton se voit ici.
	 */
	private static function getToastDetail(Sale $eSale, float $amount): string {
		return encode(self::getTotal($eSale, $amount))."\u{a0}· ".'<a href="'.SaleUi::url($eSale).'">'.s("Voir la vente n°{value}", encode($eSale['document'])).'</a>';
	}

	/**
	 * « 10 kg de Courgette », « 3 bte de Radis rond », et sans unité « 4 × Melon » : le nom du produit tel que la structure l'a écrit.
	 */
	private static function getProductQuantity(float $quantity, \product\Product $eProduct): string {

		$name = $eProduct['nameEntry'];

		if($eProduct['unit']->empty()) {
			return s("{number} × {product}", ['number' => \util\TextUi::number($quantity, NULL), 'product' => $name]);
		}

		return s("{quantity} {product}", ['quantity' => self::getQuantity($quantity, $eProduct['unit']), 'product' => self::of($name, lower: FALSE)]);

	}

	/**
	 * La quantité à la virgule que le champ affiche, et l'unité courte qui la suit.
	 */
	private static function getQuantity(float $quantity, \product\Unit $eUnit): string {

		$value = \util\TextUi::number($quantity, NULL);

		if($eUnit->empty()) {
			return $value;
		}

		return $value."\u{a0}".$eUnit['short'];

	}

	/**
	 * Le prix unitaire, tel que la vente le compte : HT quand elle compte hors taxes, et le colis quand il y en a.
	 */
	private static function getPrice(Sale $eSale, Item $eItem, bool $withPackaging = TRUE, bool $withTaxes = TRUE): string {

		if($eItem['unitPrice'] === NULL) {
			return s("sans prix");
		}

		$price = \util\TextUi::nonBreaking(\util\TextUi::money($eItem['unitPrice']).\product\UnitUi::getBy($eItem['unit'], short: TRUE));

		if($withTaxes and $eSale['hasVat'] and $eSale['taxes'] === Sale::EXCLUDING) {
			$price .= "\u{a0}".SaleUi::getTaxes(Sale::EXCLUDING);
		}

		if($withPackaging and $eItem['packaging'] !== NULL) {
			$price .= "\u{a0}· ".s("colis de {value}", self::getQuantity($eItem['packaging'], $eItem['unit']));
		}

		return $price;

	}

	private static function getAmount(Sale $eSale, float $amount): string {

		return ($eSale['hasVat'] and $eSale['taxes'] === Sale::EXCLUDING) ?
			\util\TextUi::money($amount)."\u{a0}".SaleUi::getTaxes(Sale::EXCLUDING) :
			\util\TextUi::money($amount);

	}

}
?>
