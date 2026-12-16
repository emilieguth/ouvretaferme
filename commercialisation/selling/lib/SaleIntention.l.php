<?php
namespace selling;

/**
 * « vente Sobio Mozac courgette 10 kg radis 5 bottes » : une vente confirmée du jour au client nommé, d'un
 * article par produit dit avec sa quantité, au prix que « Nouvelle vente » proposerait.
 *
 * L'objet est le client, parmi les clients actifs de la structure. Aucun complément du champ ne s'accroche
 * à la vente : les mots qui suivent le client restent en attente, et `resolve()` y lit lui-même les lignes de
 * vente (`lines`), chacune le produit par son nom, puis sa quantité et, facultative, son unité, qui doit être
 * celle du produit. Tant que la dernière ligne n'a pas de produit, ses mots le cherchent (`isSearching()`),
 * comme ceux qui précèdent le client le cherchent.
 *
 * Le verbe est obligatoire (`isExplicit()`, décidé le 18/10, Q2) : un client et une espèce peuvent porter le
 * même nom, et une récolte lue en vente écrirait une vente.
 *
 * Le prix n'est jamais tapé (Q3), il est celui que le formulaire propose : `ItemLib::getNew()` après la grille
 * du client (`GridLib::calculateByCustomer()`), puis les paliers de prix. Pour un professionnel à colisage, la
 * quantité dite est dans l'unité du produit et doit faire un nombre entier de colis (Q5), ou se dit en colis
 * (« 2 colis », V1g).
 *
 * La vente s'écrit par le chemin du formulaire : `build()` sur `SaleLib::getPropertiesCreate()`, la ligne
 * postée comme le formulaire la poste, puis `SaleLib::create()`. Elle est confirmée (Q1) et datée du jour
 * (Q4), sauf quand les puces qui précèdent l'écriture lui donnent un autre jour, un autre état ou une remise
 * (V1h, HN-B112). Annuler la supprime par `SaleLib::delete()`, tant qu'elle peut l'être (`Sale::acceptDelete()`) et
 * pendant `EntrySetting::CANCEL_DELAY`.
 */
class SaleIntentionLib extends \entry\IntentionLib {

	const LISTED = 20;

	// Chaque frappe relit la phrase entière : sans borne, un texte collé occuperait le serveur à chaque touche.
	// Cent articles passent ce que le formulaire « Nouvelle vente » accepte en un envoi.
	const LINES_MAX = 100;

	// Le colis se dit après la quantité, comme une unité, pour un article qui en a un (`Item::packaging`). Le
	// colisage est une propriété de l'article, pas une unité : sa liste vit ici, pas dans `UnitComplementLib::WORDS`.
	// Un produit peut aussi se vendre à l'unité « colis » : le mot dit alors son unité (`readPackaging()`).
	const PACKAGING_WORDS = ['colis', 'col'];

	// Le gramme se dit derrière un nombre (« 800g »), sans être une unité de vente ni de récolte : il dit un poids, que
	// le produit relit dans son unité de poids (`readUnit()`). Ses écritures sont celles que lit déjà une commande reçue.
	const GRAM_WORDS = \external\ReadLib::UNIT_ALIASES['gram'];

	// Les états que les puces de la vente proposent, parmi ceux qu'une création accepte (`Sale::properties()`,
	// `preparationStatus`) : une vente livrée ne se supprime plus (`Sale::getDeleteStatuses()`), et le lien
	// « Annuler » de sa pastille ne pourrait rien défaire.
	const STATUSES = [Sale::DRAFT, Sale::CONFIRMED, Sale::PREPARED];

	// Les remises que les puces de la vente proposent : une autre se règle sur sa fiche.
	const DISCOUNTS = [0, 5, 10, 15];

	public static function getWords(): array {
		return ['vente', 'vendu', 'vendus', 'vendre'];
	}

	public static function isExplicit(): bool {
		return TRUE;
	}

	// Un client se trouve depuis le champ vide, le choisir posant le verbe que la phrase ne devine pas.
	public static function isSearched(): bool {
		return TRUE;
	}

	/**
	 * Les produits en vente, que le champ vide cherche avec les clients : un produit se choisit avant son client,
	 * qui se demande ensuite. Le client n'est pas connu, donc ni son canal ni ses prix : un produit vendu sur l'un
	 * ou l'autre canal se propose, sous le nom que la phrase lui donne (`getProductNames()`). Seuls les noms se
	 * lisent, pour une requête qui reste légère quand elle passe à chaque frappe.
	 */
	public static function getSearchedLines(\structure\Structure $eStructure): \Collection {

		$cProduct = \product\Product::model()
			->select(['id', 'name', 'variety', 'additional', 'plant' => ['fqn'], 'variantOf' => ['name']])
			->whereStructure($eStructure)
			->where(new \Sql('private = 1 OR pro = 1'))
			->whereStatus(\product\Product::ACTIVE)
			->whereVariants(0)
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$cProductName = self::getProductNames($cProduct);

		foreach($cProductName as $eProductName) {
			$eProductName['plant'] = $cProduct[$eProductName['id']]['plant'];
		}

		return $cProductName;

	}

	/**
	 * Une vente se clôt à son écriture, et la suivante est souvent d'un autre jour : son jour ne se garde pas.
	 */
	public static function keepsDate(): bool {
		return FALSE;
	}

	// La vente se date comme la récolte (S2b) : le complément date, lu avant les articles.
	public static function getComplements(): array {
		return ['date'];
	}

	// Les articles se lisent ici, dans les mots que la date laisse.
	public static function readsRest(): bool {
		return TRUE;
	}

	public static function retainsDate(): bool {
		return TRUE;
	}

	// Rien à l'avance, rien au-delà de la borne de la récolte (`EntrySetting::PAST_DAYS`, Q4) : ce qui en sort
	// se saisit depuis la page des ventes.
	public static function getDateRefusal(string $date): ?array {
		return self::getPastRefusal($date);
	}

	// Le droit d'écrire une vente (`Sale::canWrite()`), que la lecture demande déjà : elle montre les clients
	// et les prix.
	public static function canWrite(\structure\Structure $eStructure): bool {
		return $eStructure->canWriteSelling();
	}

	// L'import d'une vente faite ailleurs : le dépôt là où l'offre l'ouvre, et sans elle son aperçu, comme le bouton de
	// l'en-tête des ventes (décidé le 2026-11-15). Rien là où l'import n'est pas ouvert.
	// Le droit de `Document::canCreate()`, écrire les ventes, est celui de l'intention (`canWrite()`), qui seule
	// est lue ici (`entry:read`). Son état se lit sur la structure de la phrase, que le champ poste, et non sur
	// `Document`, qui la prend à la connexion : la lecture ne connecte pas la structure qu'elle charge. Un document lu
	// devient une vente : l'import se ferme là où la structure ne peut pas en créer (`Sale::acceptCreate()`).
	public static function getAttach(\structure\Structure $eStructure): ?string {

		if(new Sale(['structure' => $eStructure])->acceptCreate() === FALSE) {
			return NULL;
		} else if(\external\ExternalSetting::acceptStructure($eStructure)) {
			return self::ATTACH_DEPOSIT;
		} else if(\external\ExternalSetting::isEnabled($eStructure)) {
			return self::ATTACH_PREVIEW;
		} else {
			return NULL;
		}

	}

	// La vente est confirmée pour le jour qu'elle dit : elle est à livrer et à préparer ce jour-là, et le bloc des
	// ventes à venir met ses articles en face des récoltes.
	public static function getDashboardBlocks(): array {
		return ['selling-deliveries', 'selling-preparing-today', 'selling-preparing', 'planning-sales'];
	}

	/**
	 * Les clients actifs de la structure, par nom. La phrase peut nommer n'importe lequel : la lecture les prend
	 * tous, et seule la liste se borne (`getShown()`).
	 *
	 * Les clients inactifs suivent à part (`cCustomerInactive`), pour la seule lecture d'une partie de nom
	 * (`readNamePart()`), jamais proposés ni vendus : « vente x du samedi » ne vend pas à X du mardi parce que X du
	 * samedi est inactif.
	 *
	 * `homonym` dit qu'un autre client actif porte le même nom aux accents et aux majuscules près : la phrase
	 * ne peut pas dire lequel, et le jeton de la liste ne le dirait pas mieux, puisqu'il se relit par son nom.
	 */
	public static function getObjects(\structure\Structure $eStructure, array $reading, \Collection $cElementRead = new \Collection()): \Collection {

		// Les clients ne dépendent ni du jour dit ni d'aucun complément : une seconde lecture de la même phrase
		// demande les mêmes.
		if($cElementRead->notEmpty()) {
			return $cElementRead;
		}

		$cCustomer = Customer::model()
			->select(['id', 'name', 'type', 'groups', 'discount', 'vatApplication', 'status'])
			->whereStructure($eStructure)
			->whereName('!=', NULL)
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$cCustomerActive = $cCustomer->find(fn(Customer $eCustomer) => $eCustomer['status'] === Customer::ACTIVE);
		$cCustomerActive->setProperty('cCustomerInactive', $cCustomer->find(fn(Customer $eCustomer) => $eCustomer['status'] === Customer::INACTIVE));

		$names = [];

		foreach($cCustomerActive as $eCustomer) {
			$name = implode(' ', \entry\EntryLib::split($eCustomer['name']));
			$names[$name] = ($names[$name] ?? 0) + 1;
		}

		foreach($cCustomerActive as $eCustomer) {
			$eCustomer['homonym'] = ($names[implode(' ', \entry\EntryLib::split($eCustomer['name']))] > 1);
		}

		return $cCustomerActive;

	}

	/**
	 * La liste des clients, tant que la phrase n'en nomme aucun : au plus `LISTED`, les plus servis des douze
	 * derniers mois d'abord, puis par nom. Sans frappe, ce sont ceux qui ont acheté le plus récemment ; avec
	 * une frappe, ceux qu'elle trouve dans tout le fichier. Une seule requête, groupée par client, que la
	 * frappe borne aux clients trouvés.
	 */
	public static function getShown(\structure\Structure $eStructure, array $reading, \Collection $cElement): \Collection {

		if($reading['object']->notEmpty() or $cElement->empty()) {
			$cElement->setProperty('partial', FALSE);
			return $cElement;
		}

		$cSale = Sale::model()
			->select([
				'customer',
				'sales' => new \Sql('COUNT(*)', 'int'),
				'lastDeliveredAt' => new \Sql('MAX(deliveredAt)')
			])
			->whereStructure($eStructure)
			->whereDeliveredAt('>=', date('Y-m-d', \Clock::shift('- 12 MONTHS')))
			->whereCustomer('IN', $cElement->getIds(), if: $reading['pending'] !== NULL)
			->whereCustomer('!=', NULL)
			->group('customer')
			->getCollection();

		$sales = [];
		$deliveredAt = [];

		foreach($cSale as $eSale) {
			$sales[$eSale['customer']['id']] = $eSale['sales'];
			$deliveredAt[$eSale['customer']['id']] = $eSale['lastDeliveredAt'];
		}

		// Un client sans vente sur douze mois n'a pas de ligne dans le groupement.
		foreach($cElement as $eCustomer) {
			$eCustomer['sales'] = $sales[$eCustomer['id']] ?? 0;
			$eCustomer['lastDeliveredAt'] = $deliveredAt[$eCustomer['id']] ?? '';
		}

		// Sans frappe, les clients les plus récents, rangés ensuite comme ceux qu'une frappe trouve.
		if($reading['pending'] === NULL) {

			$cElement->sort(['lastDeliveredAt' => SORT_DESC, 'name' => SORT_ASC], natural: TRUE);

			$cCustomer = self::sliceShown($cElement, self::LISTED);
			$cCustomer->sort(['sales' => SORT_DESC, 'name' => SORT_ASC], natural: TRUE);

			return $cCustomer;

		}

		$cElement->sort(['sales' => SORT_DESC, 'name' => SORT_ASC], natural: TRUE);

		return self::sliceShown($cElement, self::LISTED);

	}

	/**
	 * La phrase qui nomme un client inactif, et lui seul, le dit plutôt que de proposer d'en créer un second :
	 * « vente lefort » quand Marie Lefort est inactive, par son nom commencé, entier ou suivi d'un article.
	 * Sinon, le refus cite le mot qui tient la place du client : « vente courgette 10 kg » a oublié le sien.
	 */
	public static function getMissing(\structure\Structure $eStructure, array $reading, \Collection $cCustomer, bool $ending, bool $implicit): ?array {

		// Un actif que la frappe trouve passe devant : la liste le propose.
		if(\entry\EntryLib::findObjects($cCustomer, $reading['pending'])->notEmpty()) {
			return NULL;
		}

		$cCustomerInactive = $cCustomer->getProperty('cCustomerInactive');

		$cCustomerNamed = \entry\EntryLib::findObjects($cCustomerInactive, $reading['pending']);

		if($cCustomerNamed->count() === 1) {
			return ['reason' => 'inactive', 'object' => $cCustomerNamed->first()];
		}

		$words = \entry\EntryLib::split($reading['pending']);
		$split = self::splitNames($cCustomerInactive);

		$key = self::readName($cCustomerInactive, $words, split: $split) ?? self::readNamePart($cCustomerInactive, $words, $split);

		if($key !== NULL) {
			return ['reason' => 'inactive', 'object' => $cCustomerInactive[$key]];
		}

		return ['reason' => 'object', 'value' => \entry\EntryLib::split($reading['pending'])[0]];

	}

	/**
	 * Le client actif dont le nom est la plus longue suite de mots de la phrase (`IntentionLib::readName()`),
	 * sinon celui qu'une partie de son nom désigne seul (`readNamePart()`). Les noms se découpent une fois pour
	 * les deux lectures, le découpage étant ce qui coûte.
	 */
	public static function readObject(\Collection $cCustomer, array &$words): Customer {

		$split = self::splitNames($cCustomer);

		$key = self::readName($cCustomer, $words, split: $split) ?? self::readNamePart($cCustomer, $words, $split + self::splitNames($cCustomer->getProperty('cCustomerInactive')));

		return ($key === NULL) ? new Customer() : $cCustomer[$key];

	}

	/**
	 * La clé du client dont le nom contient, mot pour mot et à la suite, les premiers mots de la phrase :
	 * « vente marie courgette 10 kg » vend à Marie Durand, et « vente durand courgette » aussi (HN-B27). La plus
	 * longue de ces suites l'emporte, et ses mots sont retirés de `$words`. Elle ne se cherche qu'en tête, là où
	 * la phrase nomme le client, et sans pluriel : un nom de client ne s'accorde pas.
	 *
	 * Rien quand la suite est toute la phrase : « vente marie » propose les clients que la frappe trouve, la
	 * phrase pouvant encore continuer le nom, ni quand le seul mot qui la suit commence le mot suivant du nom :
	 * « vente f ma » se tape encore « F Martin ». Rien non plus quand la suite appartient aux noms différents de
	 * plusieurs clients actifs : « vente sobio » ne dit pas lequel, et un mot plus court en trouverait plus encore.
	 * Un inactif ne retient la suite que s'il couvre plus de mots tapés que tout actif : « vente x du samedi »
	 * nomme X du samedi, inactif, et ne vend pas à X du mardi, quand « vente marie courgette » vend à Marie Durand
	 * à côté de Marie Lefort, inactive. Des homonymes actifs rendent l'un d'eux, que `resolve()` refuse en le disant.
	 *
	 * `$split` porte découpés (`splitNames()`) les noms des clients actifs, `$cCustomer`, et ceux des inactifs.
	 */
	private static function readNamePart(\Collection $cCustomer, array &$words, array $split): ?int {

		if($split === []) {
			return NULL;
		}

		$positions = array_keys($words);
		$longest = max(array_map(count(...), $split));

		for($length = min(count($positions) - 1, $longest); $length > 0; $length--) {

			$part = array_slice($words, 0, $length);

			$keys = array_keys(array_filter($split, fn(array $names) => self::contains($names, $part)));

			if($keys === []) {
				continue;
			}

			// Les suites se cherchent de la plus longue à la plus courte : un inactif seul à cette longueur couvre plus
			// de mots tapés que tout actif, et c'est lui que la phrase nomme. À égalité, l'actif l'emporte, sauf quand
			// le moteur a retiré des mots juste derrière la suite (une liaison, un jour) : « vente x du samedi », où
			// « du samedi » s'est lu en jour, peut nommer en entier X du samedi, inactif.
			$keysActive = array_values(array_filter($keys, fn(int $key) => $cCustomer->offsetExists($key)));

			if(
				$keysActive === [] or
				(
					count($keysActive) < count($keys) and
					array_key_exists($positions[$length - 1] + 1, $words) === FALSE
				)
			) {
				return NULL;
			}

			$names = array_unique(array_map(fn(int $key) => implode(' ', $split[$key]), $keysActive));

			if(count($names) > 1) {
				return NULL;
			}

			// Le seul mot qui suit peut commencer le mot suivant du nom de n'importe lequel, l'inactif compris :
			// « vente marie lef » se tape encore Marie Lefort.
			if(
				count($positions) - $length === 1 and
				array_filter($keys, fn(int $key) => self::contains($split[$key], $part, $words[$positions[$length]])) !== []
			) {
				return NULL;
			}

			foreach(array_slice($positions, 0, $length) as $position) {
				unset($words[$position]);
			}

			return $keysActive[0];

		}

		return NULL;

	}

	/**
	 * Si `$names` contient `$part` mot pour mot, suivi d'un mot qui commence par `$next` quand il est dit.
	 */
	private static function contains(array $names, array $part, ?string $next = NULL): bool {

		for($start = 0; $start + count($part) <= count($names); $start++) {

			if(
				array_slice($names, $start, count($part)) === $part and
				($next === NULL or str_starts_with($names[$start + count($part)] ?? '', $next))
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les lignes de la vente, lues dans les mots qui suivent le client, chacune là où la précédente s'arrête :
	 * le nom du produit, sa quantité, puis son unité, facultative. Le nom d'un produit après une ligne complète
	 * ouvre la suivante, et un produit dit deux fois fait deux articles (`V1/plan.md` § 4, CL-12). Les mots qui
	 * ne nomment aucun produit restent en attente : la liste les cherche pour la première ligne, le moteur les
	 * refuse après une ligne complète.
	 *
	 * Le client se pose sur la vente comme `build()` le posera (`Sale::properties()`, `customer`) : le prix de
	 * chaque produit se lit dans sa base de taxes et selon son assujettissement.
	 */
	public static function resolve(\structure\Structure $eStructure, array &$reading, array $answers): void {

		$eCustomer = $reading['object'];

		if($eCustomer['homonym']) {
			\entry\EntryLib::refuse($reading, ['reason' => 'homonym', 'object' => $eCustomer]);
			return;
		}

		$eSale = self::getSale($eStructure, $eCustomer);

		// La remise dite dans la phrase, ou choisie en puce, remplace celle du client, comme sur la fiche de la vente.
		// La phrase passe devant : la puce en retire les mots qui la disaient (`complementsNamed`), et ce qui se tape
		// après une puce la corrige. Hors des bornes de la colonne, la vente garde celle du client.
		$discount = self::readDiscount($reading) ?? $answers['discount'];

		if($discount !== NULL and Sale::model()->check('discountPercent', $discount)) {
			$eSale['discountPercent'] = $discount;
		}

		if($eStructure->isVerifiedCountry() === FALSE or $eSale->acceptCreate() === FALSE) {
			\entry\EntryLib::refuse($reading, ['reason' => 'configuration']);
			return;
		}

		self::readLines($eStructure, $reading, $answers, $eSale);
		self::fillReceipt($eSale, $reading, $answers);

	}

	/**
	 * « remise 10 % », « remise 10% » ou « remise de 10 % » où que la phrase le dise après le client : ces mots sortent
	 * de ceux qui attendent les articles, et la puce qui les remplace les retire du champ (`complementsNamed`). Le
	 * signe % est exigé : sans lui, « remise 1 » commande un produit Remise, et « remise 10 € » n'est pas un pourcentage.
	 * Les mots rendus coupent le nombre de son signe, comme le champ coupe ce qu'il compare (`EntryField.matchPending()`).
	 */
	private static function readDiscount(array &$reading): ?int {

		$reading['complementsNamed']['discount'] = [];

		$pattern = '/(^|\s)(remise(\s+de)?\s+([0-9]+)\s*%)(?=\s|$)/iu';

		if($reading['pending'] === NULL or preg_match($pattern, $reading['pending'], $match) !== 1) {
			return NULL;
		}

		$reading['complementsNamed']['discount'] = [...(($match[3] === '') ? ['remise'] : ['remise', 'de']), $match[4], '%'];

		$pending = trim(preg_replace($pattern, '$1', $reading['pending'], 1));
		$reading['pending'] = ($pending === '') ? NULL : $pending;

		return (int)$match[4];

	}

	/**
	 * Les lignes elles-mêmes, de la première à celle où la phrase s'arrête : un produit encore cherché, une quantité
	 * attendue, un refus ou la vente complète, qui ne s'écrit qu'après sa confirmation.
	 */
	private static function readLines(\structure\Structure $eStructure, array &$reading, array $answers, Sale $eSale): void {

		$eCustomer = $reading['object'];

		$cProduct = SaleLib::getForSale($eSale);

		ItemLib::generateItemsByCustomer($cProduct, $eCustomer, $eSale);

		$wordsLinked = ($reading['pending'] === NULL) ? [] : \entry\EntryLib::split($reading['pending']);

		// Le mot en cours de frappe, s'il reste, est le dernier des mots en attente : le moteur les garde dans
		// l'ordre de la phrase.
		$typing = ($reading['typing'] !== NULL and $wordsLinked !== [] and end($wordsLinked) === $reading['typing']) ? array_key_last($wordsLinked) : NULL;

		// Les articles se lisent sans les liaisons, qu'aucun nom de produit, quantité ou unité ne demande. Elles
		// restent à leur place pour dire qu'un nom entier se continue (`readProduct()`) et pour chercher celui
		// qu'elles commencent (`searchLine()`).
		$words = \entry\EntryLib::withoutLinks($wordsLinked);
		$links = array_diff_key($wordsLinked, $words);

		$cProductName = self::getProductNames($cProduct);
		$productWords = self::splitNames($cProductName, TRUE);

		do {

			if(count($reading['lines']) === self::LINES_MAX) {
				\entry\EntryLib::refuse($reading, ['reason' => 'lines', 'max' => self::LINES_MAX]);
				$reading['pending'] = NULL;
				return;
			}

			// La quantité tapée avant son produit (« 10 kg carotte ») passe derrière son nom, où `readLine()` la lit
			// comme si elle le suivait (décidé le 2026-10-27). Derrière un nom que les mots ne disent pas encore en
			// entier, elle va en fin de mots, que `searchLine()` garde derrière le choix. Derrière des mots qui ne
			// commencent aucun nom, elle ne passe derrière eux que pour la première ligne, dont le refus nomme les
			// mots cherchés et non le nombre ; après une ligne, le refus redit les mots dans l'ordre tapé.
			$wordsQuantity = self::readQuantityAhead($cProduct, $cProductName, $productWords, $words, $typing);

			if($wordsQuantity !== []) {

				if($words === []) {
					self::searchQuantity($eStructure, $reading, $eSale, $cProduct, $cProductName, $productWords, $wordsQuantity, $typing);
					return;
				}

				$wordsAfter = $words;

				if(self::readProduct($cProductName, $productWords, $wordsAfter, $typing, links: $links)->notEmpty()) {
					$words = array_diff_key($words, $wordsAfter) + $wordsQuantity + $wordsAfter;
				} else if($reading['lines'] === [] or self::startsProduct($cProductName, $productWords, $words, $typing)) {
					$words += $wordsQuantity;
				} else {
					$words = $wordsQuantity + $words;
				}

			}

			$chosen = $answers['lines'][count($reading['lines'])] ?? NULL;

			$eProductRead = self::readProduct($cProductName, $productWords, $words, $typing, $chosen, $links);

			if($eProductRead->empty()) {
				self::searchLine($eStructure, $reading, $eSale, $cProduct, $cProductName, $productWords, self::withLinks($words, $links), $typing);
				return;
			}

			// Un pavé qui n'est pas une liste de cases, que seul un envoi forgé peut poster, se lit comme un pavé absent
			$keypad = $answers['keypad'][count($reading['lines'])] ?? [];

			$line = self::readLine($reading, $eSale, $cProduct, $cProductName, $productWords, $eProductRead, $chosen, $words, $typing, is_array($keypad) ? $keypad : []);

			$reading['lines'][] = $line;

			// Une ligne refusée arrête la lecture : les mots qui la suivent ne se lisent pas, et le refus ne doit pas
			// céder la place à celui des mots que personne n'a lus.
			if($reading['refusal'] !== NULL) {
				$reading['pending'] = NULL;
				return;
			}

			// Sans quantité, la ligne attend en fin de phrase. Suivie d'un mot qui commence un produit, elle est
			// refusée pour ce qui lui manque ; suivie d'un autre, c'est lui que le moteur refuse.
			if($line['eItem']->empty()) {

				// Le produit qui attend sa quantité passe en tête de la liste, au-dessus des lignes déjà tapées, qui disent
				// leur montant (`SaleIntentionUi::getAwaitingResults()`), chiffré avec le ticket (`fillReceipt()`).
				if($words === []) {
					$reading['pending'] = NULL;
				} else if(\entry\EntryLib::findObjects($cProductName, reset($words), start: TRUE)->notEmpty()) {
					\entry\EntryLib::refuse($reading, ['reason' => 'quantityMissing', 'product' => $line['eProduct']]);
					$reading['pending'] = NULL;
				} else {
					$reading['pending'] = implode(' ', $words);
				}

				return;

			}

		} while($words !== []);

		$reading['pending'] = NULL;

		// La ligne complète propose le produit suivant, dès sa quantité tapée : la liste de la première ligne, sans frappe.
		$reading['lines'][array_key_last($reading['lines'])]['cProduct'] = self::getProductsShown($eStructure, $eCustomer, $cProduct, FALSE);

		self::fillAmounts($eSale, $reading);

		$items = [];

		$positionLast = array_key_last($reading['lines']);

		foreach($reading['lines'] as $position => $line) {

			$items[] = [
				'eItem' => $line['eItem'],
				'quantity' => $line['quantity'],
				'validated' => self::isValidated($position, $positionLast, $answers),
				'amount' => $line['amount'],
			];

		}

		// Chaque article tient dans sa colonne, la somme doit tenir dans celle de la vente : sans quoi l'écriture
		// échoue en base, après une confirmation affichée.
		if(Sale::model()->check('priceIncludingVat', $eSale['priceIncludingVat']) === FALSE) {
			\entry\EntryLib::refuse($reading, ['reason' => 'priceBounds']);
			$reading['pending'] = NULL;
			return;
		}

		$reading['confirmation'] = [
			'eSale' => $eSale,
			'items' => $items,
			'amount' => match($eSale['taxes']) {
				Sale::INCLUDING => $eSale['priceIncludingVat'],
				Sale::EXCLUDING => $eSale['priceExcludingVat'],
			},
			'date' => $reading['date'],
			// La dernière ligne se tape encore tant qu'elle n'a pas de jeton validé, les jetons des lignes étant toujours
			// en tête : la vente ne s'écrit qu'après elle (HN-B113).
			'current' => ($positionLast >= $answers['done']),
			// L'état arrive du navigateur : hors de ceux que les puces proposent, la vente reste confirmée.
			'status' => in_array($answers['status'], self::STATUSES, TRUE) ? $answers['status'] : Sale::CONFIRMED,
		];

		$reading['outcome'] = \entry\EntryLib::WRITE;

	}

	/**
	 * Une ligne est validée par le geste qui la fige en jeton (`done`), ou par le produit tapé à sa suite : qui passe
	 * au suivant sans valider a fini la ligne, et la lui faire valider en plus ralentirait la saisie d'un trait
	 * (décidé le 2026-10-27). La dernière tapée reste en cours.
	 */
	private static function isValidated(int $position, int $positionLast, array $answers): bool {
		return ($position < $answers['done'] or $position < $positionLast);
	}

	/**
	 * Le total des articles validés, lu taux par taux comme celui de la vente : la dernière validée retombe sur le
	 * même.
	 */
	private static function getAmountValidated(Sale $eSale, \Collection $cItem): float {
		return round(array_sum(array_column(SaleLib::getVatByRate($cItem, $eSale['taxes']), 'amount')), 2);
	}

	/**
	 * Le ticket de la vente, que le champ du « + » montre à côté de sa liste (`SaleIntentionUi::getReceipt()`) :
	 * les articles validés, chacun à sa place dans la phrase, et leurs totaux, remise faite. Il se remplit
	 * à chaque étape où la lecture s'arrête, produit cherché, quantité attendue, refus ou vente complète, et les montants
	 * se chiffrent donc ici pour toutes. Le calcul ne lit rien en base : refait sur la vente complète, qui l'a déjà joué
	 * pour borner son total, il rend les mêmes montants.
	 */
	private static function fillReceipt(Sale $eSale, array &$reading, array $answers): void {

		self::fillAmounts($eSale, $reading);

		$items = [];
		$cItem = new \Collection();

		$positionLast = array_key_last($reading['lines']);

		foreach($reading['lines'] as $position => $line) {

			if($line['eItem']->notEmpty() and self::isValidated($position, $positionLast, $answers)) {

				$items[$position] = [
					'eItem' => $line['eItem'],
					'quantity' => $line['quantity'],
				];

				$cItem[] = $line['eItem'];

			}

		}

		$amount = self::getAmountValidated($eSale, $cItem);

		$reading['receipt'] = [
			'eSale' => $eSale,
			'items' => $items,
			'amount' => $amount,
			// Les totaux taux par taux, comme la vente les écrit (`SaleLib::fillTotals()`).
			'vatByRate' => SaleLib::getVatByRate($cItem, $eSale['taxes']),
			// Ce que la remise ôte, dans les taxes de la vente : le prix des articles avant elle, moins leur total.
			'discount' => round(array_sum($cItem->getColumn('price')) - $amount, 2),
		];

	}

	/**
	 * Les totaux de la vente, remise faite, comme les écrira le calcul de `SaleLib::recalculate()`, que la création
	 * des articles joue en forçant la remise, et le montant de chaque ligne qui a son article (`amount`), avant la
	 * remise : il se lit sur l'article, que la remise de la vente ôte ensuite de leur total, au ticket comme sur la
	 * vente (HN-B113).
	 */
	private static function fillAmounts(Sale $eSale, array &$reading): void {

		$cItem = new \Collection();

		foreach($reading['lines'] as $line) {

			if($line['eItem']->notEmpty()) {
				ItemLib::prepareDiscountable($line['eItem']);
				ItemLib::prepareVatRate($line['eItem']);
				$cItem[] = $line['eItem'];
			}

		}

		SaleLib::applyDiscount($eSale, $cItem, TRUE);
		SaleLib::fillTotals($eSale, $cItem);

		foreach($reading['lines'] as $position => $line) {

			if($line['eItem']->notEmpty()) {
				$reading['lines'][$position]['amount'] = $line['eItem']['price'];
			}

		}

	}

	/**
	 * La ligne que les mots cherchent encore, faute de nommer un produit en entier : la liste propose ce qu'ils
	 * trouvent, et rien de trouvé refuse la phrase. Après une ligne complète, des mots qui ne trouvent rien ne
	 * cherchent rien : ils restent en attente, et le moteur dit qu'il ne les comprend pas.
	 *
	 * Deux produits du même nom ont chacun leur ligne, que leur prix et leur colis distinguent : le jeton choisi
	 * porte l'id du produit (`readLine()`).
	 * Quand la phrase continue après un nom que plusieurs produits commencent (« courgette 10 kg » face à
	 * « Courgette 14 - 21 cm »), la liste les propose sur les premiers mots seuls, et seuls ces mots restent en
	 * attente : le choix les remplace, la quantité tapée reste (`rest`). Cette quantité choisit dans la liste comme
	 * celle tapée avant tout produit (`searchQuantity()`) : les produits que son unité ou son colis contredit n'y
	 * sont plus, sauf quand aucun ne s'y vend.
	 */
	private static function searchLine(\structure\Structure $eStructure, array &$reading, Sale $eSale, \Collection $cProduct, \Collection $cProductName, array $productWords, array $words, ?int $typing): void {

		// Plus de mots que le plus long nom ne trouvent rien : la recherche part de ceux qu'un nom peut couvrir, ses
		// liaisons en plus (`getSpan()`).
		$wordsSearched = [];
		$span = self::getSpan($productWords);

		foreach($words as $position => $word) {

			if(in_array($word, \entry\EntrySetting::LINKS, TRUE) === FALSE) {

				if($span === 0) {
					break;
				}

				$span--;

			}

			$wordsSearched[$position] = $word;

		}

		$pending = ($words === []) ? NULL : implode(' ', $words);

		$cProductNameFound = self::findProductNames($cProductName, ($wordsSearched === []) ? NULL : implode(' ', $wordsSearched));

		while($cProductNameFound->empty() and count($wordsSearched) > 1) {
			array_pop($wordsSearched);
			$cProductNameFound = self::findProductNames($cProductName, implode(' ', $wordsSearched));
		}

		if($cProductNameFound->empty() and $reading['lines'] !== []) {
			$reading['pending'] = $pending;
			return;
		}

		$reading['pending'] = ($wordsSearched === []) ? NULL : implode(' ', $wordsSearched);

		// Une liaison en tête du reste liait la recherche aux mots qui la suivent, et la recherche s'est arrêtée
		// avant elle. Remise seule dans le champ, elle ne lierait plus rien.
		$rest = array_values(array_diff_key($words, $wordsSearched));

		while($rest !== [] and in_array($rest[0], \entry\EntrySetting::LINKS, TRUE)) {
			array_shift($rest);
		}

		$cProductFound = $cProduct->findByKeys($cProductNameFound->getIds());

		// Sans produit qui se vende dans la quantité dite, la liste reste entière : le choix fait dire à la lecture
		// l'unité du produit (`readLine()`), que la liste vide tairait.
		$wordsRest = array_diff_key($words, $wordsSearched);
		$wordsQuantity = self::readQuantityAhead($cProduct, $cProductName, $productWords, $wordsRest, $typing);

		if($wordsQuantity !== []) {

			$cProductSold = $cProductFound->find(fn(\product\Product $eProduct) => self::acceptQuantity($eProduct, $wordsQuantity, $typing));

			if($cProductSold->notEmpty()) {
				$cProductFound = $cProductSold;
			}

		}

		$reading['lines'][] = [
			'eSale' => $eSale,
			'eProduct' => new \product\Product(),
			'cProduct' => self::getProductsShown($eStructure, $reading['object'], $cProductFound, $words !== []),
			'eItem' => new Item(),
			'quantity' => NULL,
			'packaged' => FALSE,
			'rest' => $rest,
			'token' => FALSE,
			'items' => [],
			'amount' => NULL,
		];

		// Une faute de frappe sur le produit propose ses noms proches, comme sur l'objet de toute intention (HN-B114) :
		// ici l'objet est le client, déjà lu, et le produit est la ligne, que le refus montre (`getRefusalResults()`).
		// Du plus proche au plus loin (`EntryLib::findClose()`), et entre noms aussi proches, comme la liste des
		// produits, le plus vendu au client d'abord.
		if($cProductNameFound->empty()) {

			$cProductShown = self::getProductsShown($eStructure, $reading['object'], $cProduct->findByKeys(\entry\EntryLib::findClose($cProductName, $reading['pending'])->getKeys()), TRUE);

			// Relus dans l'ordre des ventes, les noms aussi proches le gardent (`findClose()`, tri stable).
			$cProductClose = $cProductShown->findByKeys(\entry\EntryLib::findClose($cProductName->findByKeys($cProductShown->getKeys()), $reading['pending'])->getKeys());
			$cProductClose->setProperty('partial', $cProductShown->getProperty('partial'));

			$reading['lines'][array_key_last($reading['lines'])]['cProduct'] = $cProductClose;

			\entry\EntryLib::refuse($reading, ['reason' => 'product', 'value' => $reading['pending']]);
		}

	}

	/**
	 * Les produits que la frappe trouve par le nom du champ, ou par le nom long d'une variante, famille en tête,
	 * qu'on a pu prendre l'habitude de taper (« carottes » trouve Carotte botte primeur).
	 */
	private static function findProductNames(\Collection $cProductName, ?string $pending): \Collection {

		$cProductNameFound = \entry\EntryLib::findObjects($cProductName, $pending);

		foreach(\entry\EntryLib::findObjects($cProductName->getProperty('cProductNameLong'), $pending) as $id => $eProductNameLong) {
			$cProductNameFound[$id] = $cProductName[$id];
		}

		return $cProductNameFound;

	}

	/**
	 * La quantité tapée avant tout produit (« vente Sobio Mozac 10 kg ») attend le sien : la liste propose ceux
	 * qui se vendent dans l'unité dite, tous quand elle n'en dit pas, chacun avec l'article que la quantité y
	 * ferait (`items`, par id de produit). Le choix pose le produit devant la quantité, qui reste à la frappe
	 * (`rest`), et la ligne se relit comme tapée dans l'ordre du nom puis de la quantité.
	 */
	private static function searchQuantity(\structure\Structure $eStructure, array &$reading, Sale $eSale, \Collection $cProduct, \Collection $cProductName, array $productWords, array $wordsQuantity, ?int $typing): void {

		$words = $wordsQuantity;

		$quantity = self::readQuantity($words, $typing);

		if($quantity !== NULL and $quantity <= 0.0) {
			\entry\EntryLib::refuse($reading, ['reason' => 'quantity']);
			$reading['pending'] = NULL;
			return;
		}

		$cProductSold = $cProduct->find(fn(\product\Product $eProduct) => self::acceptQuantity($eProduct, $wordsQuantity, $typing));

		$cProductShown = self::getProductsShown($eStructure, $reading['object'], $cProductSold, FALSE);

		$items = [];

		foreach($cProductShown as $eProduct) {

			// La ligne d'essai lit la quantité sur chaque produit comme si elle le suivait : son refus éventuel
			// (prix manquant, nombre entier) n'est pas celui de la phrase, le produit reste proposé sans montant.
			$readingProduct = $reading;
			$words = $wordsQuantity;

			$line = self::readLine($readingProduct, $eSale, $cProduct, $cProductName, $productWords, $cProductName[$eProduct['id']], $eProduct['id'], $words, $typing);

			$items[$eProduct['id']] = [
				'eItem' => $line['eItem'],
				'quantity' => $line['quantity'],
				'amount' => $line['eItem']->empty() ? NULL : $line['eItem']['price'],
			];

		}

		$reading['pending'] = NULL;

		$reading['lines'][] = [
			'eSale' => $eSale,
			'eProduct' => new \product\Product(),
			'cProduct' => $cProductShown,
			'eItem' => new Item(),
			'quantity' => NULL,
			'packaged' => FALSE,
			'rest' => array_values($wordsQuantity),
			'token' => FALSE,
			'items' => $items,
			'amount' => NULL,
		];

		if($cProductShown->empty()) {

			$position = array_key_last($wordsQuantity);
			$units = \entry\UnitComplementLib::getUnits($wordsQuantity[$position], $position === $typing);

			// Un mot que tous les produits refusent ne peut être qu'une unité du vocabulaire ou le colis
			// (`isQuantityWord()`). Un début de mot qui en désigne plusieurs les voit toutes refusées : le refus peut
			// nommer la première.
			if(count($wordsQuantity) === 1) {
				\entry\EntryLib::refuse($reading, ['reason' => 'product', 'value' => NULL]);
			} else if($units !== []) {
				\entry\EntryLib::refuse($reading, ['reason' => 'productUnit', 'unit' => $units[0]]);
			} else {
				\entry\EntryLib::refuse($reading, ['reason' => 'productPackaging']);
			}

		}

	}

	/**
	 * Le produit se vend-il dans la quantité dite avant lui ? Toujours quand elle ne dit qu'un nombre ; quand elle
	 * dit une unité ou le colis, s'il les relit comme `readLine()` les lirait derrière son nom.
	 */
	private static function acceptQuantity(\product\Product $eProduct, array $wordsQuantity, ?int $typing): bool {

		$words = $wordsQuantity;
		self::readQuantity($words, $typing);

		if($words === []) {
			return TRUE;
		}

		$packaged = self::readPackaging($words, $typing, $eProduct['item'], $eProduct['unit']);
		$unit = ($packaged === NULL) ? self::readUnit($words, $typing, $eProduct['unit']) : NULL;

		return ($words === [] and $packaged !== FALSE and $unit !== FALSE);

	}

	/**
	 * La quantité qui ouvre les mots sans commencer un nom de produit, avec le mot d'unité ou de colis qui la
	 * suit, retirée des mots. Le mot qui suit le nombre n'en est l'unité que s'il ne commence pas un produit et
	 * qu'un produit au moins le relit (`readPackaging()`, `readUnit()`). Rien quand les mots commencent par un
	 * produit : un nombre qui fait partie d'un nom reste ce nom, et la quantité qui suit une ligne lui revient
	 * avant d'être lue ici.
	 */
	private static function readQuantityAhead(\Collection $cProduct, \Collection $cProductName, array $productWords, array &$words, ?int $typing): array {

		// Un nombre que `readQuantity()` retire sans le rendre (« 0 » en cours de frappe, qui commence 0,5) est
		// déjà une quantité. Le nombre se lit avant le nom, qui coûte une lecture de tous les produits.
		$wordsRead = $words;
		self::readQuantity($wordsRead, $typing);

		if(
			count($wordsRead) === count($words) or
			self::startsProduct($cProductName, $productWords, $words, $typing)
		) {
			return [];
		}

		if(
			$wordsRead !== [] and
			self::startsProduct($cProductName, $productWords, $wordsRead, $typing) === FALSE and
			self::isQuantityWord($cProduct, $wordsRead, $typing)
		) {
			unset($wordsRead[array_key_first($wordsRead)]);
		}

		$wordsQuantity = array_diff_key($words, $wordsRead);
		$words = $wordsRead;

		return $wordsQuantity;

	}

	/**
	 * Le premier des mots dit-il l'unité ou le colis d'un des produits ? Dès qu'il y a un produit, un mot du
	 * vocabulaire des unités le dit toujours, pour refuser l'unité qu'aucun produit ne relit plutôt que la taire.
	 */
	private static function isQuantityWord(\Collection $cProduct, array $words, ?int $typing): bool {

		foreach($cProduct as $eProduct) {

			$wordsRead = $words;

			if(
				self::readPackaging($wordsRead, $typing, $eProduct['item'], $eProduct['unit']) !== NULL or
				self::readUnit($wordsRead, $typing, $eProduct['unit']) !== NULL
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * La quantité d'un article refusé, dans Vendu comme l'article accepté la compterait (`countPackaging()`) : en colis
	 * quand elle en fait un nombre entier, au détail sinon, même sans unité dite, où l'article accepté serait refusé.
	 * Le refus de la lecture, lui, reste celui qu'elle a dit. Le montant suit la case (`showPrice()`).
	 */
	private static function showQuantity(Item $eItem, float $quantity, ?bool $packaged): void {

		if($packaged or $eItem['packaging'] === NULL) {
			$eItem['number'] = $quantity;
		} else {
			self::countPackaging($eItem, $quantity, TRUE);
		}

		self::showPrice($eItem);

	}

	/**
	 * Le montant d'un article refusé, calculé sur les cases telles qu'elles se montrent, comme dans le pavé de l'étal,
	 * sauf sous le cadenas du prix unitaire, où c'est lui qui est tapé.
	 */
	private static function showPrice(Item $eItem): void {

		if(
			$eItem['locked'] !== Item::UNIT_PRICE and
			$eItem['unitPrice'] !== NULL and
			$eItem['number'] !== NULL
		) {
			$eItem['price'] = $eItem->calcPrice();
		}

	}

	/**
	 * Un colis compte `packaging` unités du produit, et l'article compte des colis (`Item::calcPrice()`). Une quantité
	 * dite dans l'unité du produit qui n'en fait pas un nombre entier se vend au détail, sans colis, comme le formulaire
	 * « Nouvelle vente » l'admet (`Item::packaging`, facultatif), quand `$retail` le permet : sinon l'article reste tel
	 * quel, et la méthode répond FALSE.
	 */
	private static function countPackaging(Item $eItem, float $quantity, bool $retail): bool {

		$number = $quantity / $eItem['packaging'];

		if(round($number, 4) === round($number)) {
			$eItem['number'] = round($number);
			return TRUE;
		}

		if($retail === FALSE) {
			return FALSE;
		}

		$eItem['packaging'] = NULL;
		$eItem['number'] = $quantity;

		return TRUE;

	}

	/**
	 * La ligne d'un produit nommé : la quantité qui suit son nom, l'unité qui suit la quantité, puis l'article
	 * qu'elles font, au prix du produit pour ce client. L'article reste vide tant que la quantité manque, ou
	 * quand la ligne est refusée.
	 *
	 * La quantité et l'unité se lisent avant tout refus de la ligne : un mot laissé en attente ferait dire au
	 * moteur qu'il ne le comprend pas, à la place de la raison du refus. L'unité dite départage aussi deux
	 * produits du même nom (`readHomonym()`), et le produit choisi dans la liste, dont le jeton porte l'id
	 * (`$chosen`, réponse `lines` du moteur), se désigne seul parmi ceux de son nom.
	 *
	 * « 2 colis » compte des colis : la quantité de la ligne est alors dans l'unité du produit, colis
	 * multipliés (`packaged`). Le jeton d'un article au colis dit le nombre de colis, sauf quand l'unité du produit
	 * s'appelle elle-même « colis » (`unitPackaging`) : le mot s'y relirait comme l'unité, et la quantité se dit alors
	 * dans l'unité (`SaleIntentionUi::getLineLabel()`).
	 */
	private static function readLine(array &$reading, Sale $eSale, \Collection $cProduct, \Collection $cProductName, array $productWords, \product\Product $eProductRead, ?int $chosen, array &$words, ?int $typing, array $keypad = []): array {

		$eProduct = $cProduct[$eProductRead['id']];

		$quantity = self::readQuantity($words, $typing);

		$homonym = $eProductRead['homonym'];

		if(
			$homonym and
			$chosen !== NULL and
			$cProductName->offsetExists($chosen) and
			$cProductName[$chosen]['key'] === $eProductRead['key']
		) {
			$eProduct = $cProduct[$chosen];
			$homonym = FALSE;
		}

		// Les cases du pavé valent pour le produit sur lequel elles ont été changées, qu'elles nomment : la phrase qui
		// en nomme un autre à cette place les laisse.
		if((int)($keypad['product'] ?? 0) !== $eProduct['id']) {
			$keypad = [];
		}

		// Les cases du pavé changent l'article de la grille avant la quantité : le colisage qu'elles posent ou retirent
		// dit ce que compte le nombre de la phrase.
		$eItem = clone $eProduct['item'];
		$failKeypad = ($keypad === []) ? NULL : self::readKeypad($eItem, $keypad);

		$packaged = NULL;
		$conversion = 1.0;

		if($homonym) {

			$unit = NULL;

			$eProductUnit = self::readHomonym($cProduct, $cProductName, $eProductRead, $words, $typing, $packaged, $conversion);

			if($eProductUnit->notEmpty()) {
				$eProduct = $eProductUnit;
				$homonym = FALSE;
				$unit = TRUE;
			}

		} else if(self::startsProduct($cProductName, $productWords, $words, $typing)) {
			$unit = NULL;
		} else {
			$packaged = self::readPackaging($words, $typing, $eItem, $eProduct['unit']);
			$unit = ($packaged === NULL) ? self::readUnit($words, $typing, $eProduct['unit'], $conversion) : NULL;
		}

		// Un nombre seul, sur un produit qui se compte en colis comme dans son unité, compte des colis : la case
		// Colisage du pavé le montre, et sa croix fait taper l'unité (`SaleIntentionUi::getPad()`).
		if(
			$homonym === FALSE and
			$packaged === NULL and
			$unit === NULL and
			$eItem['packaging'] !== NULL and
			self::isUnitAsked($eProduct['unit'])
		) {
			$packaged = TRUE;
		}

		// Arrondie à la précision de l'article (`Item::number`), la quantité dite en grammes ne garde pas l'écart du
		// calcul en flottants : 700 fois 0,001 ne fait pas exactement 0,7.
		if($quantity !== NULL and $unit === TRUE) {
			$quantity = round($quantity * $conversion, 4);
		}

		$line = [
			'eSale' => $eSale,
			'eProduct' => $eProduct,
			'cProduct' => new \Collection(),
			'eItem' => new Item(),
			'quantity' => $quantity,
			'packaged' => ($packaged === TRUE),
			'unitPackaging' => self::isUnitPackaging($eProduct['unit']),
			// L'article que montre le pavé, lu ou refusé, avec la quantité dite (`SaleIntentionUi::getPad()`).
			'eItemShown' => new Item(),
			// Les cases que la personne a changées (`readKeypad()`).
			'keypad' => $keypad,
			'rest' => [],
			// La ligne vient-elle d'un jeton ? Sa quantité est alors déjà dite, une frappe en cours ne la touche pas.
			'token' => ($chosen !== NULL),
			'items' => [],
			// Le montant de l'article avant la remise, que `fillAmounts()` pose sur les lignes qui en ont un.
			'amount' => NULL,
		];

		if($homonym) {
			\entry\EntryLib::refuse($reading, ['reason' => 'productHomonym', 'product' => $eProduct]);
			return $line;
		}

		// Le produit d'un homonyme départagé par son unité n'est pas celui que les cases ont lu
		if($eItem['product']->is($eProduct) === FALSE) {
			$eItem = clone $eProduct['item'];
		}

		$line['eItemShown'] = $eItem;

		// Refusées, la quantité dite et la valeur tapée restent dans leur case, où le refus se dit : le pavé que la
		// lecture suivante rebâtit les montre encore.
		if($failKeypad !== NULL) {

			if($quantity !== NULL) {
				self::showQuantity($eItem, $quantity, $packaged);
			}

			$value = $keypad[$failKeypad['property']] ?? NULL;

			// Un colisage nul ôterait sa case du pavé (`KeypadUi::getPackagingField()`), et son refus avec : elle garde le
			// colisage qu'elle avait, sous lequel le refus se dit, tant que le champ reposte le 0 tapé (`changePad()`)
			if(
				is_numeric($value) and
				($failKeypad['property'] !== 'packaging' or (float)$value !== 0.0)
			) {

				match($failKeypad['property']) {
					'unitPriceDiscount' => $eItem->merge([
						'unitPriceInitial' => $eItem['unitPriceInitial'] ?? $eItem['unitPrice'],
						'unitPrice' => (float)$value
					]),
					'unitPrice', 'price', 'packaging' => $eItem[$failKeypad['property']] = (float)$value,
					default => NULL
				};

				// Le montant suit la valeur refusée, sauf quand c'est lui qui l'est
				if($failKeypad['property'] !== 'price') {
					self::showPrice($eItem);
				}

			}

			\entry\EntryLib::refuse($reading, ['reason' => 'keypad'] + $failKeypad);
			return $line;

		}

		if($eItem['unitPrice'] === NULL) {
			\entry\EntryLib::refuse($reading, ['reason' => 'price', 'product' => $eProduct]);
			return $line;
		}

		if($unit === FALSE) {
			\entry\EntryLib::refuse($reading, ['reason' => 'unit', 'product' => $eProduct]);
			return $line;
		}

		if($packaged === FALSE) {
			\entry\EntryLib::refuse($reading, ['reason' => 'packagingNone', 'product' => $eProduct]);
			return $line;
		}

		if($quantity === NULL) {
			return $line;
		}

		$eItem['number'] = $quantity;

		// Refusée, la quantité dite reste dans sa case, où le refus se dit, avec le montant qu'elle ferait
		if($quantity <= 0.0) {
			self::showQuantity($eItem, $quantity, $packaged);
			\entry\EntryLib::refuse($reading, ['reason' => 'quantity']);
			return $line;
		}

		if($packaged) {

			if($quantity !== round($quantity)) {
				self::showQuantity($eItem, $quantity, $packaged);
				\entry\EntryLib::refuse($reading, ['reason' => 'packagingWhole']);
				return $line;
			}

			$eItem['number'] = $quantity;

		} else if(
			$eProduct['unit']->notEmpty() and
			$eProduct['unit']['type'] === \product\Unit::INTEGER and
			$quantity !== round($quantity)
		) {
			self::showQuantity($eItem, $quantity, $packaged);
			\entry\EntryLib::refuse($reading, ['reason' => 'whole', 'product' => $eProduct]);
			return $line;
		} else if(
			$eItem['packaging'] !== NULL and
			self::countPackaging($eItem, $quantity, $unit === TRUE) === FALSE
		) {
			$packaging = $eItem['packaging'];
			self::showQuantity($eItem, $quantity, $packaged);
			\entry\EntryLib::refuse($reading, ['reason' => 'packaging', 'product' => $eProduct, 'packaging' => $packaging]);
			return $line;
		}

		// Un prix tapé dans sa case est celui de l'article : les paliers de remise sur volume ne le changent pas
		if($keypad === []) {
			self::applyPriceSteps($eItem);
		}

		// Le cadenas sur le prix unitaire le déduit du montant tapé, que `build()` a borné. Sur le montant, celui-ci se
		// calcule, et se borne avant `ItemLib::preparePricing()`, qui lève une exception hors des bornes.
		if($eItem['locked'] === Item::UNIT_PRICE) {
			ItemLib::prepareDiscountable($eItem);
			ItemLib::preparePricing($eItem);
		} else {

			$eItem['price'] = $eItem->calcPrice();

			if(Item::model()->check('price', $eItem['price']) === FALSE) {
				\entry\EntryLib::refuse($reading, ['reason' => 'priceBounds']);
				return $line;
			}

		}

		// La quantité d'une ligne reste le nombre dit tant que son article n'est pas construit, que le pavé suit
		// (`SaleIntentionUi::getPad()`) : en colis, elle ne passe dans l'unité du produit qu'avec l'article accepté,
		// qui garde le nombre de colis.
		if($packaged) {
			$line['quantity'] = $quantity * $eItem['packaging'];
		}

		$line['eItem'] = $eItem;

		return $line;

	}

	/**
	 * Les cases du pavé que la personne a changées, sur l'article de la grille : le prix unitaire, saisi hors taxes
	 * ou toutes taxes comprises, le prix remisé, le colisage, le cadenas et le montant, construits comme sur une ligne
	 * de caisse (`ItemLib::getPropertiesCreateMarketSale()`), sans la quantité, que la phrase dit. Le refus de
	 * `build()` revient avec la propriété sous laquelle il se dit, `NULL` sans refus.
	 */
	private static function readKeypad(Item $eItem, array $keypad): ?array {

		// La quantité est celle de la phrase, où le pavé réécrit Vendu : le cadenas posé sur elle laisse le montant
		// se calculer sur elle.
		if(($keypad['locked'] ?? NULL) === Item::NUMBER) {
			$keypad['locked'] = Item::PRICE;
		}

		// La saisie ne vend que des produits, comme la vente qu'elle écrit (`prepare()`) : le colisage d'un service tombe
		$eItem['nature'] = Item::GOOD;

		$fw = new \FailWatch();

		$eItem->build(array_values(array_diff(ItemLib::getPropertiesCreateMarketSale(), ['number'])), $keypad);

		// Pas de `validate()` : le refus ne s'affiche pas en bandeau, il revient à la lecture, qui le dit sous sa case
		if($fw->ok()) {
			return NULL;
		}

		// Le refus se dit sous une case du pavé, et seul le fail en nomme la propriété : son wrapper quand l'étape en
		// pose un, son nom sinon (`Module::propriete.etape`).
		[$package, $failName, $arguments, $wrapper] = last($fw->get());

		return [
			'package' => $package,
			'fail' => $failName,
			'arguments' => $arguments,
			'property' => $wrapper ?? explode('.', explode('::', $failName)[1])[0],
		];

	}

	/**
	 * Les premiers mots de la phrase qui appartiennent aux noms de plusieurs clients actifs, quand la phrase
	 * continue : « vente sobio melon 5 », avec Sobio Mozac et Sobio Riom, propose les deux et garde « melon 5 »
	 * derrière celui choisi (HN-B33). La plus longue suite l'emporte, par la règle de `readNamePart()` : celle
	 * qu'un inactif seul couvre ne propose rien, la phrase se refuse.
	 */
	public static function readAmbiguous(\Collection $cCustomer, array $words): ?array {

		$words = array_values($words);
		$split = self::splitNames($cCustomer) + self::splitNames($cCustomer->getProperty('cCustomerInactive'));

		if($split === []) {
			return NULL;
		}

		for($length = min(count($words) - 1, max(array_map(count(...), $split))); $length > 0; $length--) {

			$part = array_slice($words, 0, $length);

			$keys = array_keys(array_filter($split, fn(array $names) => self::contains($names, $part)));

			if($keys === []) {
				continue;
			}

			$keysActive = array_filter($keys, fn(int $key) => $cCustomer->offsetExists($key));

			// Le mot qui suit peut continuer le nom de l'un d'eux, l'inactif compris : « vente marie lefort » nomme
			// Marie Lefort en entier, que la phrase ne propose pas avec Marie Durand.
			if(
				$keysActive === [] or
				array_filter($keys, fn(int $key) => self::contains($split[$key], $part, $words[$length])) !== []
			) {
				return NULL;
			}

			return $part;

		}

		return NULL;

	}

	/**
	 * Tant que la ligne n'a pas de produit, les mots en attente le cherchent : le moteur ne les refuse pas, la
	 * liste les propose.
	 */
	public static function isSearching(array $reading): bool {

		return (
			$reading['lines'] === [] or
			$reading['lines'][array_key_last($reading['lines'])]['eProduct']->empty()
		);

	}

	/**
	 * La vente telle que le formulaire la pose avant de la construire (`selling/sale:create`), et le client
	 * tel que `build()` le reprend : son type, sa base de taxes, sa remise et son assujettissement.
	 */
	private static function getSale(\structure\Structure $eStructure, Customer $eCustomer): Sale {

		$eSale = new Sale([
			'structure' => $eStructure,
			'profile' => Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'discountPercent' => $eCustomer['discount'],
			'discountValue' => 0.0,
		]);

		$eSale['taxes'] = $eSale->getTaxesFromType();

		SaleLib::fillVat($eSale);

		return $eSale;

	}

	/**
	 * La liste des produits, tant que la ligne n'en nomme aucun : au plus `LISTED`, ceux que le client a le plus
	 * achetés sur douze mois d'abord. Avec une frappe, elle range ainsi, puis par nom, ce que la frappe trouve
	 * dans tout le catalogue. Sans frappe, les plus vendus de la structure complètent les achats du client
	 * quand il en a moins de `LISTED`. Ces deux comptages ne se jouent que pendant que la liste s'affiche,
	 * jamais une fois le produit nommé, et celui de la structure, qui lit toute l'année de la structure, seulement
	 * quand il complète.
	 */
	private static function getProductsShown(\structure\Structure $eStructure, Customer $eCustomer, \Collection $cProduct, bool $typed): \Collection {

		if($cProduct->empty()) {
			$cProduct->setProperty('partial', FALSE);
			return $cProduct;
		}

		$since = date('Y-m-d', \Clock::shift('- 12 MONTHS'));

		$salesCustomer = self::countItems(
			new ItemModel()
				->whereStructure($eStructure)
				->whereCustomer($eCustomer)
				->whereDeliveredAt('>=', $since)
				->whereProduct('IN', $cProduct->getIds(), if: $typed)
		);

		$sales = [];

		if($typed === FALSE and count($salesCustomer) < self::LISTED) {
			$sales = self::countItems(
				new ItemModel()
					->whereStructure($eStructure)
					->whereDeliveredAt('>=', $since)
			);
		}

		// Un produit sans vente sur douze mois n'a pas de ligne dans les groupements.
		foreach($cProduct as $eProduct) {
			$eProduct['salesCustomer'] = $salesCustomer[$eProduct['id']] ?? 0;
			$eProduct['sales'] = $sales[$eProduct['id']] ?? 0;
		}

		$cProduct->sort(['salesCustomer' => SORT_DESC, 'sales' => SORT_DESC, 'nameEntry' => SORT_ASC], natural: TRUE);

		return self::sliceShown($cProduct, self::LISTED);

	}

	/**
	 * Le nombre de lignes de vente de chaque produit que la requête retient, par id de produit.
	 */
	private static function countItems(ItemModel $mItem): array {

		$cItem = $mItem
			->select([
				'product',
				'sales' => new \Sql('COUNT(*)', 'int')
			])
			->whereProduct('!=', NULL)
			->group('product')
			->getCollection();

		$sales = [];

		foreach($cItem as $eItem) {
			$sales[$eItem['product']['id']] = $eItem['sales'];
		}

		return $sales;

	}

	/**
	 * Le nom d'un produit dans la phrase, le seul que le champ lui donne, de la liste au ticket : celui de
	 * l'article, sans les signes isolés qu'un nom porte parfois (« Aubergine - gros volume »), qu'on ne dit pas en
	 * vendant. Une variante dont le nom ne partage aucun mot avec celui de sa famille le prend en tête, sans le
	 * tiret qui les joint (« Liqueur framboise ») : seul, son nom ne dirait pas ce qu'on vend. Elle s'en passe dès
	 * qu'un mot les relie, au singulier comme au pluriel (« Carotte botte primeur » sous Carottes), où la famille
	 * n'ajouterait qu'une redite à lire et à taper (décidé le 2026-10-31). Elle la reprend quand son nom seul
	 * rejoindrait celui d'un autre produit (« Concombres Concombre épineux » face à un « Concombre épineux »), à
	 * condition que le nom long n'en rejoigne aucun. Le nom long reste celui qu'on a pris l'habitude de taper : la
	 * lecture et la recherche le reconnaissent encore (`cProductNameLong`). Lorsque le nom seul en désigne
	 * plusieurs, la variété puis le complément s'y ajoutent, chacun seulement vers un nom que nul autre produit
	 * ne porte : c'est eux qui les
	 * séparent dans la liste et dans le jeton, qui se relit par son nom, et le nom allongé ne doit pas en
	 * rejoindre un autre (« Aubergine » de variété Graffiti face à « Aubergine graffiti »).
	 * `homonym` dit qu'un autre produit de la vente porte encore le même, que seule l'unité dite peut alors
	 * départager (`readHomonym()`). Le nom se pose aussi sur le produit (`nameEntry`) : son jeton le redit
	 * dans la phrase relue, qui doit le retrouver.
	 */
	private static function getProductNames(\Collection $cProduct): \Collection {

		$getKey = fn(string $name) => implode(' ', \entry\EntryLib::split($name));
		$clean = fn(string $name) => trim(preg_replace('/(^|\s)[^\p{L}\p{N}\s]+(?=\s|$)/u', '', $name));

		$names = [];
		$namesLong = [];

		foreach($cProduct as $eProduct) {

			$name = $eProduct['name'];

			if($eProduct['variantOf']->notEmpty() and $eProduct->getNameWithPrincipal($name) !== $name) {

				$nameLong = $clean($eProduct['variantOf']['name'].' '.$name);

				if(self::sharesWord($eProduct['variantOf']['name'], $name)) {
					$namesLong[$eProduct['id']] = $nameLong;
				} else {
					$name = $nameLong;
				}

			}

			$names[$eProduct['id']] = $clean($name);

		}

		$keys = array_count_values(array_map($getKey, $names));
		$keysLong = array_count_values(array_map($getKey, $namesLong));

		foreach($namesLong as $id => $nameLong) {

			if(
				$keys[$getKey($names[$id])] > 1 and
				array_key_exists($getKey($nameLong), $keys) === FALSE and
				$keysLong[$getKey($nameLong)] === 1
			) {
				$names[$id] = $nameLong;
				unset($namesLong[$id]);
			}

		}

		foreach(['variety', 'additional'] as $property) {

			$keys = array_count_values(array_map($getKey, $names));

			foreach($cProduct as $eProduct) {

				$name = $names[$eProduct['id']];

				if($keys[$getKey($name)] === 1 or $eProduct[$property] === NULL) {
					continue;
				}

				$nameLonger = $clean($name.' '.$eProduct[$property]);

				if(array_key_exists($getKey($nameLonger), $keys) === FALSE) {
					$names[$eProduct['id']] = $nameLonger;
				}

			}

		}

		$keys = array_count_values(array_map($getKey, $names));

		$cProductName = new \Collection();
		$cProductNameLong = new \Collection();

		foreach($cProduct as $eProduct) {

			$eProduct['nameEntry'] = $names[$eProduct['id']];

			$key = $getKey($names[$eProduct['id']]);

			$cProductName[$eProduct['id']] = new \product\Product([
				'id' => $eProduct['id'],
				'name' => $names[$eProduct['id']],
				'key' => $key,
				'homonym' => ($keys[$key] > 1),
			]);

			if(array_key_exists($eProduct['id'], $namesLong)) {
				$cProductNameLong[$eProduct['id']] = new \product\Product([
					'id' => $eProduct['id'],
					'name' => $namesLong[$eProduct['id']],
				]);
			}

		}

		$cProductName->setProperty('cProductNameLong', $cProductNameLong);
		$cProductName->setProperty('productWordsLong', self::splitNames($cProductNameLong, TRUE));

		return $cProductName;

	}

	/**
	 * Deux noms ont-ils un mot en commun, liaisons et nombres mis à part, l'un au singulier et l'autre au pluriel
	 * comme la lecture les accorde (`IntentionLib::readName()`) : « Carotte » et « Carottes », « Chou » et « Choux ».
	 */
	private static function sharesWord(string $name, string $nameOther): bool {

		$getWords = fn(string $name) => array_filter(
			\entry\EntryLib::withoutLinks(\entry\EntryLib::split($name)),
			fn(string $word) => preg_match('/\p{L}/u', $word) === 1
		);

		$wordsOther = $getWords($nameOther);

		foreach($getWords($name) as $word) {

			foreach($wordsOther as $wordOther) {

				if(
					in_array($word, [$wordOther, $wordOther.'s', $wordOther.'x'], TRUE) or
					in_array($wordOther, [$word.'s', $word.'x'], TRUE)
				) {
					return TRUE;
				}

			}

		}

		return FALSE;

	}

	/**
	 * Parmi les produits du même nom que celui lu, celui dont la phrase dit l'unité (« basilic 2 bottes » face
	 * à un basilic au kilo), ou le seul qui se vend au colis à ce client quand elle dit « colis » (`$packaged`),
	 * le mot retiré des mots. Un produit vide quand rien n'est dit, ou quand le mot en désigne encore plusieurs.
	 * `$conversion` est celle que l'unité dite donne au produit retenu (`readUnit()`).
	 */
	private static function readHomonym(\Collection $cProduct, \Collection $cProductName, \product\Product $eProductRead, array &$words, ?int $typing, ?bool &$packaged, float &$conversion): \product\Product {

		$found = [];
		$conversions = [];
		$foundPackaged = [];

		foreach($cProductName->find(fn($eProductName) => $eProductName['key'] === $eProductRead['key']) as $eProductName) {

			$eProduct = $cProduct[$eProductName['id']];

			$wordsRead = $words;

			if(self::readPackaging($wordsRead, $typing, $eProduct['item'], $eProduct['unit']) === TRUE) {
				$foundPackaged[$eProductName['id']] = $wordsRead;
				continue;
			}

			$wordsRead = $words;

			if(self::readUnit($wordsRead, $typing, $eProduct['unit'], $conversions[$eProductName['id']]) === TRUE) {
				$found[$eProductName['id']] = $wordsRead;
			}

		}

		// « colis » qui dit l'unité de l'un et le colisage de l'autre ne départage rien.
		if($foundPackaged !== [] and $found !== []) {
			return new \product\Product();
		}

		if($foundPackaged !== []) {
			$found = $foundPackaged;
		}

		if(count($found) !== 1) {
			return new \product\Product();
		}

		if($foundPackaged !== []) {
			$packaged = TRUE;
		} else {
			$conversion = $conversions[array_key_first($found)];
		}

		$words = reset($found);

		return $cProduct[array_key_first($found)];

	}

	/**
	 * Le colis que dit le premier des mots, retiré des mots : `TRUE` quand l'article se vend au colis à ce client,
	 * `FALSE` quand il ne s'y vend pas, `NULL` si le mot n'est pas dit. En cours de frappe, son début (« co ») ne
	 * le dit que pour un article à colis : ailleurs, il peut encore commencer autre chose, et un début qui
	 * commence aussi un nom de produit reste à ce nom sur un produit déjà lu (`startsProduct()`, dans
	 * `readLine()`). Un mot qui dit l'unité du produit est son unité et non son colis : « 2 colis » d'un produit
	 * à l'unité colis en compte deux.
	 */
	private static function readPackaging(array &$words, ?int $typing, Item $eItem, \product\Unit $eUnit): ?bool {

		$position = array_key_first($words);

		if($position === NULL) {
			return NULL;
		}

		$wordsUnit = $words;

		if(self::readUnit($wordsUnit, $typing, $eUnit) === TRUE) {
			return NULL;
		}

		$word = $words[$position];

		if(in_array($word, self::PACKAGING_WORDS, TRUE)) {
			unset($words[$position]);
			return ($eItem['packaging'] !== NULL);
		}

		if(
			$position === $typing and
			$eItem['packaging'] !== NULL and
			array_filter(self::PACKAGING_WORDS, fn(string $packagingWord) => str_starts_with($packagingWord, $word)) !== []
		) {
			unset($words[$position]);
			return TRUE;
		}

		return NULL;

	}

	/**
	 * Le nom de produit que les mots disent en entier à partir du premier, celui de `getProductNames()`, par
	 * `readName()`, les liaisons retirées des deux côtés : le moteur les a déjà retirées des mots en attente. Un
	 * nom fini par le mot en cours de frappe ne nomme pas encore le produit quand d'autres continuent ce mot :
	 * « courgette » se lit tant que « Courgette ronde » ne le continue pas. Seuls les premiers mots, autant que
	 * le plus long nom, se lisent : une phrase de cent articles ne se recopie pas à chacun.
	 *
	 * Le produit d'un jeton (`$chosen`) se lit d'abord par son seul nom. Son libellé met la quantité juste
	 * derrière (`SaleIntentionUi::getLineLabel()`), et le nom le plus long lirait un autre produit dans
	 * « Oignon jaune 5 kg » quand un « Oignon jaune - 5 kg » existe : l'article validé deviendrait un produit
	 * qui attend sa quantité.
	 */
	private static function readProduct(\Collection $cProductName, array $productWords, array &$words, ?int $typing, ?int $chosen = NULL, array $links = []): \product\Product {

		$window = array_slice($words, 0, self::getSpan($productWords), TRUE);

		if($chosen !== NULL and $cProductName->offsetExists($chosen)) {

			$windowRead = $window;

			if(self::readName(new \Collection([$chosen => $cProductName[$chosen]]), $windowRead, withoutLinks: TRUE, anchored: TRUE, split: [$chosen => $productWords[$chosen]]) !== NULL) {

				foreach(array_keys(array_diff_key($window, $windowRead)) as $position) {
					unset($words[$position]);
				}

				return $cProductName[$chosen];

			}

		}

		// Le nom long d'une variante, famille en tête (« carottes carotte botte primeur »), passe avant les noms du
		// champ : la famille seule (« carottes ») en nommerait un autre, et le reste ne se lirait plus.
		$cProductNameLong = $cProductName->getProperty('cProductNameLong');

		foreach([[$cProductNameLong, $cProductName->getProperty('productWordsLong')], [$cProductName, $productWords]] as [$cProductNameRead, $productWordsRead]) {

			if($cProductNameRead->empty()) {
				continue;
			}

			$windowRead = array_slice($words, 0, self::getSpan($productWordsRead), TRUE);
			$named = $windowRead;

			$key = self::readName($cProductNameRead, $windowRead, withoutLinks: TRUE, anchored: TRUE, split: $productWordsRead);

			if($key === NULL) {
				continue;
			}

			$named = array_diff_key($named, $windowRead);

			if($typing !== NULL and array_key_exists($typing, $named)) {

				if(\entry\EntryLib::findObjects($cProductNameRead, implode(' ', $named), start: TRUE)->count() > 1) {
					return new \product\Product();
				}

			}

			// Un nom entier que les mots suivants continuent dans un nom plus long (« tomate cerise », face à Tomate et à
			// Tomate cerise barquette) n'est pas celui qu'on dit : la ligne cherche parmi les noms qui le continuent
			// (`searchLine()`).
			if(self::isContinued($cProductNameRead, $cProductNameRead[$key], self::getWordsAfter(self::withLinks($words, $links), $named))) {
				return new \product\Product();
			}

			foreach(array_keys($named) as $position) {
				unset($words[$position]);
			}

			return $cProductName[$key];

		}

		return new \product\Product();

	}

	/**
	 * Les mots commencent-ils par le nom d'un produit ? Un mot d'unité peut ouvrir le nom de la ligne suivante
	 * (« courgette 10 pot de miel 2 ») : il est alors le produit, pas l'unité de la ligne qui précède.
	 */
	private static function startsProduct(\Collection $cProductName, array $productWords, array $words, ?int $typing): bool {

		// Le gramme, même en cours de frappe et même s'il commence un nom (« g » de Gingembre), est une unité et non un
		// produit : lu comme un produit, il laisserait le nombre tapé avant lui compter 800 kilos ou 800 barquettes. Une
		// lettre de plus en fait un début de nom.
		$position = array_key_first($words);

		if($position !== NULL and in_array($words[$position], self::GRAM_WORDS, TRUE)) {
			return FALSE;
		}

		// Les mots qui finissent par celui en cours de frappe et commencent un nom (« b » de betterave, « sans p »
		// de Sans prix, « 4 s » de 4 saisons) ne sont encore ni une unité ni une quantité.
		if($typing !== NULL and array_key_last($words) === $typing and \entry\EntryLib::findObjects($cProductName, implode(' ', $words), start: TRUE)->notEmpty()) {
			return TRUE;
		}

		$window = array_slice($words, 0, self::getSpan($productWords), TRUE);

		return self::readProduct($cProductName, $productWords, $window, $typing)->notEmpty();

	}

	/**
	 * Les mots avec les liaisons tapées derrière chacun d'eux, dans l'ordre où les articles les lisent : une
	 * quantité tapée avant son produit passe derrière son nom (`readLines()`), et sa liaison la suit.
	 */
	private static function withLinks(array $words, array $links): array {

		$wordsLinked = [];

		foreach($words as $position => $word) {

			$wordsLinked[$position] = $word;

			for($positionLink = $position + 1; array_key_exists($positionLink, $links); $positionLink++) {
				$wordsLinked[$positionLink] = $links[$positionLink];
			}

		}

		return $wordsLinked;

	}

	/**
	 * Le nombre de mots du plus long nom : un nom ancré au premier mot ne se lit pas au-delà.
	 */
	private static function getSpan(array $productWords): int {
		return max([1, ...array_map(count(...), $productWords)]);
	}

	/**
	 * Le nombre que dit le premier des mots, entier ou décimal, à la virgule comme au point, retiré des mots. En
	 * cours de frappe, « 12, » vaut déjà 12, et « 0 » ou « 0, » commencent 0,5 sans être encore une quantité nulle.
	 * Un nombre négatif se lit aussi, pour que la ligne le refuse comme une quantité nulle, et non comme un mot que
	 * personne ne comprend.
	 */
	private static function readQuantity(array &$words, ?int $typing): ?float {

		$position = array_key_first($words);

		if(
			$position === NULL or
			preg_match('/^(-?[0-9]+)([.,]([0-9]*))?$/', $words[$position], $match) === 0 or
			(($match[3] ?? '') === '' and ($match[2] ?? '') !== '' and $position !== $typing)
		) {
			return NULL;
		}

		unset($words[$position]);

		$quantity = (float)($match[1].'.'.($match[3] ?? '0'));

		return ($quantity === 0.0 and $position === $typing) ? NULL : $quantity;

	}

	/**
	 * L'unité du produit s'appelle-t-elle « colis » ? Le mot du colis s'y relit alors comme l'unité, avant le colisage
	 * (`readPackaging()`) : « 2 colis » y vend deux unités au détail, quel que soit le colisage.
	 */
	private static function isUnitPackaging(\product\Unit $eUnit): bool {

		$words = [self::PACKAGING_WORDS[0]];

		return (self::readUnit($words, NULL, $eUnit) === TRUE);

	}

	/**
	 * Faut-il demander à un nombre seul s'il compte des colis ou des unités du produit ? Oui quand l'unité a un
	 * nom fait de lettres, que la puce peut taper et que `readUnit()` relit ; le mot lui-même est choisi par
	 * l'interface (`SaleIntentionUi::getUnitWord()`). Non pour un produit sans unité, dont l'unité ne se tape pas
	 * (« m² ») ou qui se vend à l'unité « colis » : un nombre seul s'y lit dans l'unité.
	 */
	private static function isUnitAsked(\product\Unit $eUnit): bool {

		if($eUnit->empty()) {
			return FALSE;
		}

		// Il faut un mot de lettres, qu'une personne tape, pour chacun des deux nombres, et aucun ne dit le colis.
		// La puce, elle, tape l'abrégé dès qu'il se relit, « p. » compris (`SaleIntentionUi::getUnitWord()`).
		$typable = fn(string $name) => (preg_match('/^\p{L}+$/u', $name) === 1);

		foreach([$eUnit['singular'], $eUnit['plural'], $eUnit['short']] as $name) {
			if($typable($name) and in_array(\entry\EntryLib::split($name)[0], self::PACKAGING_WORDS, TRUE)) {
				return FALSE;
			}
		}

		return (
			($typable($eUnit['singular']) or $typable($eUnit['short'])) and
			($typable($eUnit['plural']) or $typable($eUnit['short']))
		);

	}

	/**
	 * L'unité que dit le premier des mots, retirée des mots : `TRUE` quand elle est celle du produit, `FALSE`
	 * quand c'en est une autre, `NULL` si aucune n'est dite. Un mot est l'unité du produit s'il en est un nom
	 * (singulier, pluriel, abrégé), ou s'il désigne la même unité de récolte que son singulier ou son pluriel
	 * (« kilos » pour « kg »), ou s'il les commence en cours de frappe. Une autre unité est un mot du vocabulaire des unités (`UnitComplementLib::WORDS`).
	 *
	 * Le gramme est l'unité d'un produit qui se compte en poids, et `$conversion` dit alors combien d'unités du produit
	 * vaut un gramme : « 800 g » de tomates au kilo en vend 0,8. Il en vaut une pour toute autre unité dite.
	 */
	private static function readUnit(array &$words, ?int $typing, \product\Unit $eUnit, ?float &$conversion = NULL): ?bool {

		$conversion = 1.0;

		$unitWords = [];

		if($eUnit->notEmpty()) {

			$getWord = function(string $name): ?string {
				$split = \entry\EntryLib::split($name);
				return (count($split) === 1) ? $split[0] : NULL;
			};

			$nameWords = array_filter([$getWord($eUnit['singular']), $getWord($eUnit['plural'])]);
			$unitWords = array_filter([...$nameWords, $getWord($eUnit['short'])]);

			// L'unité qui s'appelle « colis » se dit par chacun des mots du colis : « col », que `readPackaging()` lirait
			// sinon comme le colisage, y dit la même chose que « colis » (`isUnitPackaging()`).
			if(array_intersect($unitWords, self::PACKAGING_WORDS) !== []) {
				$unitWords = [...$unitWords, ...self::PACKAGING_WORDS];
			}

			// Les équivalents ne partent que des noms entiers : un abrégé se partage entre deux unités, « bte » dit
			// la botte comme la boite, et la boite gagnerait les bottes.
			foreach(\entry\UnitComplementLib::WORDS as $word => $unit) {

				foreach($nameWords as $unitWord) {

					if(in_array($unit, \entry\UnitComplementLib::getUnits($unitWord, FALSE), TRUE)) {
						$unitWords[] = $word;
						break;
					}

				}

			}

		}

		$position = array_key_first($words);

		if($position === NULL) {
			return NULL;
		}

		$word = $words[$position];

		$own = (
			in_array($word, $unitWords, TRUE) or
			($position === $typing and array_filter($unitWords, fn(string $unitWord) => str_starts_with($unitWord, $word)) !== [])
		);

		if($own) {
			unset($words[$position]);
			return TRUE;
		}

		// Un produit qui compte des objets, ou qui n'a pas d'unité, refuse le gramme comme une autre unité.
		if(in_array($word, self::GRAM_WORDS, TRUE)) {

			unset($words[$position]);

			$conversionGram = $eUnit->empty() ? NULL : \product\UnitLib::getConversion(new \product\Unit(['fqn' => 'gram']), $eUnit);

			if($conversionGram === NULL) {
				return FALSE;
			}

			$conversion = $conversionGram;

			return TRUE;

		}

		if(\entry\UnitComplementLib::getUnits($word, $position === $typing) !== []) {
			unset($words[$position]);
			return FALSE;
		}

		return NULL;

	}

	/**
	 * Le palier de prix que la quantité atteint, comme l'import d'un ticket le prend (`external\ImportLib`) : le
	 * prix de base passe en prix initial, et le palier en prix unitaire.
	 */
	private static function applyPriceSteps(Item $eItem): void {

		$base = $eItem['unitPriceInitial'] ?? $eItem['unitPrice'];
		$unitPrice = $eItem->getPriceStepsUnitPrice($eItem['number']);

		if($unitPrice !== $base) {
			$eItem['unitPriceInitial'] = $base;
			$eItem['unitPrice'] = $unitPrice;
		}

	}

	/**
	 * La vente construite par `build()` sur les propriétés du formulaire, avec les lignes postées comme il les
	 * poste (`ItemLib::buildFromInput()`, un tableau par propriété indexé par position, un article par ligne lue) :
	 * le client actif de la structure, la date, la gamme et le statut s'y valident comme dans « Nouvelle vente ».
	 */
	public static function prepare(\structure\Structure $eStructure, array &$reading): void {

		$confirmation = $reading['confirmation'];

		$eSale = new Sale([
			'structure' => $eStructure,
			'profile' => Sale::SALE,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		$eSale->validate('canCreate', 'acceptCreate');

		$input = [
			'customer' => $reading['object']['id'],
			'deliveredAt' => $confirmation['date'],
			'source' => 'sale-direct',
			'productsList' => TRUE,
			'preparationStatus' => $confirmation['status'],
			'discountPercent' => $confirmation['eSale']['discountPercent'],
		];

		foreach($confirmation['items'] as $position => ['eItem' => $eItem]) {
			$input['product'][$position] = $eItem['product']['id'];
			$input['nature'][$position] = Item::GOOD;
			$input['organic'][$position] = $eItem['organic'];
			$input['qualities'][$position] = $eItem['qualities'];
			$input['name'][$position] = NULL;
			$input['unit'][$position] = $eItem['unit'];
			$input['locked'][$position] = $eItem['locked'];
			$input['number'][$position] = $eItem['number'];
			$input['price'][$position] = ($eItem['locked'] === Item::PRICE) ? NULL : $eItem['price'];
			$input['unitPrice'][$position] = $eItem['unitPriceInitial'] ?? $eItem['unitPrice'];
			$input['unitPriceDiscount'][$position] = ($eItem['unitPriceInitial'] === NULL) ? NULL : $eItem['unitPrice'];
			$input['packaging'][$position] = $eItem['packaging'];
			$input['vatRate'][$position] = $eItem['vatRate'];
		}

		// La remise que sa puce a réglée s'écrit avec la vente, que « Nouvelle vente » pose sans elle et que sa
		// fiche corrige ensuite. Le client la pose d'abord (`Sale::properties()`, `customer`), elle la remplace.
		$eSale->build([...SaleLib::getPropertiesCreate()($eSale), 'discountPercent'], $input, new \PropertyList('create'));

		$reading['eSale'] = $eSale;

	}

	public static function write(\structure\Structure $eStructure, array &$reading): void {

		SaleLib::create($reading['eSale']);

	}

	/**
	 * Le ticket d'annulation, posé une fois l'écriture validée, comme celui d'une récolte
	 * (`HarvestIntentionLib::afterCommit()`).
	 */
	public static function afterCommit(\structure\Structure $eStructure, array &$reading): void {

		$ticket = bin2hex(random_bytes(16));

		\Cache::redis()->set(self::getCancelKey($eStructure, $ticket), [
			'user' => \user\ConnectionLib::getOnline()['id'],
			'sale' => $reading['eSale']['id'],
		], \entry\EntrySetting::CANCEL_DELAY);

		$reading['undo'] = ['intention' => 'sale', 'ticket' => $ticket];

	}

	public static function getCancelKey(\structure\Structure $eStructure, string $ticket): string {
		return 'entry-cancel-sale-'.$eStructure['id'].'-'.$ticket;
	}

	public static function getModel(): \ModuleModel {
		return Sale::model();
	}

	public static function getCancelFail(): string {
		return 'selling\Sale::entryCancellable';
	}

	/**
	 * La vente que la saisie a écrite et que son auteur peut encore annuler : le jeton désigne un ticket vivant,
	 * qui porte l'utilisateur connecté, et la vente est de la structure, créée par lui. Une vente qui a changé
	 * depuis (payée, livrée, facturée) ne se supprime plus d'ici : le refus renvoie à sa page.
	 */
	public static function getCancellation(\structure\Structure $eStructure, string $ticket): ?array {

		if(preg_match('/^[0-9a-f]{32}$/', $ticket) !== 1) {
			return NULL;
		}

		$eUserOnline = \user\ConnectionLib::getOnline();

		$key = self::getCancelKey($eStructure, $ticket);
		$value = \Cache::redis()->get($key);

		if($value === FALSE or $value['user'] !== $eUserOnline['id']) {
			return NULL;
		}

		$eSale = Sale::model()
			->select(Sale::getSelection())
			->whereId($value['sale'])
			->whereStructure($eStructure)
			->whereCreatedBy($eUserOnline)
			->get();

		if($eSale->empty()) {
			return NULL;
		}

		$eSale->validate('canDelete');

		if($eSale->acceptDelete() === FALSE) {
			Sale::fail('entryChanged', [$eSale]);
		}

		return [
			'eSale' => $eSale,
			'date' => $eSale['deliveredAt'],
			'key' => $key,
		];

	}

	/**
	 * La vente part par `SaleLib::delete()`, qui la relit sous verrou et ne supprime rien de ce que
	 * `acceptDelete()` refuse alors : une vente encore là après l'appel a changé entre-temps, une vente déjà
	 * absente a été annulée par une autre demande. Ni l'une ni l'autre n'a rien écrit.
	 */
	public static function cancel(array $cancellation): bool {

		$eSale = $cancellation['eSale'];

		if(Sale::model()->whereId($eSale['id'])->exists() === FALSE) {
			return FALSE;
		}

		SaleLib::delete($eSale);

		return (Sale::model()->whereId($eSale['id'])->exists() === FALSE);

	}

	/**
	 * Le ticket part avec l'annulation validée : elle ne se rejoue pas.
	 */
	public static function afterCancel(\structure\Structure $eStructure, array $cancellation): void {
		\Cache::redis()->delete($cancellation['key']);
	}

}
?>
