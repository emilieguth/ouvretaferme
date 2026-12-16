<?php
namespace company;

/**
 * Le dictionnaire des articles reçus : chaque couple vendeur et libellé du parc, avec la nature que les
 * réponses du classement lui donnent. Un article entre à la réception de sa facture, et la file le fait
 * classer par chaque fournisseur de `ReaderLib::getSuppliers()` (`ReaderLib::classify()`), chaque réponse
 * écrite dans `ranking` à son arrivée.
 *
 * Aucune requête ne joint la base commune et celle d'une structure : les lignes se lisent dans la base de
 * la structure, puis les articles s'écrivent en base commune par leur clé.
 *
 * ⚠️ Seuls le nom du vendeur et le libellé partent aux modèles, sous l'id de l'article : ni SIREN, ni
 * montant, ni structure, ni plan.
 */
class DictionaryItemLib extends DictionaryItemCrud {

	const CLASSIFY = 'company.dictionary-item-classify';

	/** Lignes par appel, comme sur le banc qui a mesuré la consigne. */
	const BATCH = 50;

	/**
	 * La durée laissée à un passage de la file, sous les deux heures de `QueueLib::EXPIRE` : au-delà, la
	 * file reprend la tâche et la sert une seconde fois pendant que la première tourne encore.
	 */
	const DURATION = 90 * 60;

	/** La fenêtre des gestes que la veille compte. */
	const WATCH_DAYS = 30;

	/** Les lignes de chaque liste de la veille, avant « Voir les N ». */
	const WATCH_ROWS = 5;

	/** Les listes de la veille, dans l'ordre de la carte. */
	const WATCH_LISTS = ['accountsChanged', 'naturesChanged', 'disagreements', 'generalists', 'unclassified'];

	/** Le nombre de natures à partir duquel un vendeur est un généraliste. */
	const GENERALIST_NATURES = 3;

	public static function getPropertiesCreate(?string $origin = NULL): array {

		return ['siren', 'direction', 'itemKey', 'itemName', 'sellerName'];

	}

	/**
	 * Le vendeur annonce un SIREN mais peut déclarer un SIRET.
	 */
	public static function getSiren(string $identifier): string {

		return substr(preg_replace('/[^0-9]/', '', $identifier), 0, 9);

	}

	/**
	 * Un libellé qui ne porte aucun caractère latin, idéogrammes, alphabet grec, symboles seuls,
	 * se replie sur un condensé de sa graphie, préfixé `hash-`. Le tiret est ce qui le distingue à
	 * l'œil d'une clé normalisée, qui ne contient que des lettres et des chiffres.
	 *
	 * Sans ce repli l'article n'a pas de clé, donc ni ligne au dictionnaire ni nature : il est
	 * invisible au lieu d'être classé. Une translittération le rendrait lisible mais laisserait
	 * dehors les libellés faits de ponctuation, sur lesquels elle rend elle aussi la chaîne vide.
	 *
	 * ⚠️ Prix du repli : il compare les libellés au caractère près, quand la clé normalisée absorbe la
	 * casse, les accents et la ponctuation. Une pleine chasse contre une demi-chasse, un tiret contre
	 * un autre tiret, et le même article entre deux fois au dictionnaire. C'est le prix de toute clé
	 * exacte, et il ne se paie que sur des libellés qu'aucune normalisation ne sait lire.
	 *
	 * Un libellé qui ne porte que des invisibles reste sans clé.
	 */
	public static function getItemKey(string $itemName): string {

		$name = self::getItemDecoded($itemName);
		$key = str_replace(' ', '', self::getItemNormalized($itemName));

		if($key !== '') {
			return $key;
		}

		// trim() ne connaît que les espaces ascii. Un libellé qui n'est fait que d'invisibles, espaces
		// insécables, largeur nulle, BOM, n'est pas un article : le faire entrer au dictionnaire
		// donnerait aux modèles un libellé que personne ne peut lire
		if(preg_replace('/[\p{Z}\p{C}\s]+/u', '', $name) === '') {
			return '';
		}

		// Recomposition avant le condensé : la même chaîne circule en NFC ou en NFD selon l'émetteur,
		// et sans elle le même libellé du même vendeur occuperait deux lignes du dictionnaire
		return 'hash-'.hash('sha256', \Normalizer::normalize($name, \Normalizer::NFC));

	}

	private static function getItemDecoded(string $itemName): string {

		return mb_strtolower(trim(html_entity_decode($itemName, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

	}

	private static function getItemNormalized(string $itemName): string {

		// Les seules ligatures que la décomposition canonique ne défait pas
		$normalized = strtr(self::getItemDecoded($itemName), ['œ' => 'oe', 'æ' => 'ae', 'ø' => 'o', 'ß' => 'ss']);

		$normalized = preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::normalize($normalized, \Normalizer::NFD));

		return trim(preg_replace('/[^a-z0-9]+/', ' ', $normalized));

	}

	/**
	 * Le classement part aux modèles, une fonction des offres payantes de la comptabilité
	 * (décidé le 2026-11-16) : seule une structure qui tient sa comptabilité dans une offre de Gestion ou de
	 * Pilotage fait entrer ses articles. L'offre se lit comme les écrans comptables la lisent
	 * (`StructureLib::validateAccounting()`), donc la gratuité d'avant l'ouverture des offres, un essai et un
	 * Pilotage offert par l'équipe la tiennent aussi (décidé le 2026-11-16).
	 *
	 * La structure doit aussi avoir accepté le partage de ses données : une structure qui n'a jamais répondu
	 * n'envoie rien, comme une structure qui a refusé (décidé le 2026-11-16).
	 */
	public static function acceptStructure(\structure\Structure $eStructure): bool {

		return (
			$eStructure->hasAccounting() and
			self::hasConsent($eStructure) and
			$eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
		);

	}

	/**
	 * Le consentement se relit en base à chaque envoi : une synchronisation longue tient la structure
	 * lue à son départ, et un retrait donné entre-temps doit arrêter l'envoi suivant.
	 */
	private static function hasConsent(\structure\Structure $eStructure): bool {

		return \structure\Structure::model()
			->whereId($eStructure)
			->getValue('consentData') === TRUE;

	}

	/**
	 * À la réception d'une facture, ses articles entrent au dictionnaire, et la file est poussée si l'un
	 * d'eux est neuf.
	 */
	public static function pushByInvoicing(\structure\Structure $eStructure, \invoicing\Invoicing $eInvoicing): void {

		if(self::acceptPush($eStructure) === FALSE) {
			return;
		}

		self::pushItems(\invoicing\InvoicingLib::getByDirection(\invoicing\Invoicing::IN, $eInvoicing));

	}

	/**
	 * À l'activation de la comptabilité, les factures déjà reçues de la structure, dont la base est branchée.
	 * Une offre prise plus tard ne fait rien entrer de ce qui a été reçu avant (décidé le 2026-11-16).
	 */
	public static function pushByStructure(\structure\Structure $eStructure): void {

		if(self::acceptPush($eStructure) === FALSE) {
			return;
		}

		self::pushItems(\invoicing\InvoicingLib::getByDirection(\invoicing\Invoicing::IN));

	}

	/**
	 * Les écarts de registre (décor, captures, test, école, formation, apprenant) restent hors du parc, et
	 * l'instance de démonstration ne s'écarte pas par ses ids, qui sont ceux de sa propre base : rien n'en
	 * sort vers le parc.
	 */
	private static function acceptPush(\structure\Structure $eStructure): bool {

		return (
			OTF_DEMO === FALSE and
			CompanyLib::isExcludedFromRegister($eStructure) === FALSE and
			self::acceptStructure($eStructure)
		);

	}

	// Privée pour que la réception et l'activation n'y arrivent que derrière les gardes d'acceptPush()
	private static function pushItems(\Collection $cInvoicing): void {

		if(self::createCollection(self::prepareByInvoicing($cInvoicing)) > 0) {
			self::push();
		}

	}

	/**
	 * Une seule tâche pour tout le parc : l'action est globale, d'où la référence et l'élément à 0. Un
	 * élément NULL passerait par `insert()` sans l'unicité qui fond deux poussées en une.
	 *
	 * Sans classement déclaré, aucune tâche ne naît, et les articles restent en attente.
	 */
	public static function push(): void {

		if(ReaderLib::exists() === FALSE) {
			return;
		}

		\queue\QueueLib::push(0, self::CLASSIFY, 0);

	}

	public static function pushPending(): void {

		if(DictionaryItem::model()->whereStatus(DictionaryItem::PENDING)->exists()) {
			self::push();
		}

	}

	/**
	 * Les articles des factures d'achat, un par couple vendeur et libellé, le premier libellé vu donnant
	 * la graphie. Une autofacturation reçue est une vente, elle n'apporte rien. Un avoir entre comme une
	 * facture : son article est le même. Sans SIREN lisible, aucun vendeur ne se partage entre structures,
	 * et la ligne n'entre pas, comme une ligne dont la clé est vide ou trop longue pour l'index unique. Une
	 * ligne de groupe ou d'information n'est pas un article (`Line::isAccountable()`) : elle n'entre pas non plus.
	 *
	 * Ces lignes s'écartent avant `build()`, aux bornes du schéma : un refus de `build()` se compte dans
	 * tous les `FailWatch` ouverts (`Fail::log()`), dont celui de la synchronisation qui reçoit la facture,
	 * et une ligne qui n'est pas un article ferait échouer la réception. Ce qui atteint `build()` tient donc
	 * dans le schéma, et un refus y serait un défaut du code : il lève.
	 *
	 * @return \Collection<DictionaryItem> indexée par `siren|itemKey`
	 */
	public static function prepareByInvoicing(\Collection $cInvoicing): \Collection {

		[$sirenMin, $sirenMax] = DictionaryItem::model()->getPropertyRange('siren');
		[$itemKeyMin, $itemKeyMax] = DictionaryItem::model()->getPropertyRange('itemKey');

		$cDictionaryItem = new \Collection();

		foreach($cInvoicing as $eInvoicing) {

			if(
				$eInvoicing->isBuyer() === FALSE or
				$eInvoicing['seller']->empty() or
				$eInvoicing['seller']['siren'] === NULL
			) {
				continue;
			}

			$siren = self::getSiren($eInvoicing['seller']['siren']);

			if(strlen($siren) < $sirenMin or strlen($siren) > $sirenMax) {
				continue;
			}

			$sellerName = $eInvoicing['seller']->getInvoiceName();

			foreach($eInvoicing['cLine'] as $eLine) {

				if($eLine->isAccountable() === FALSE) {
					continue;
				}

				$itemKey = self::getItemKey($eLine['name']);

				if(strlen($itemKey) < $itemKeyMin or strlen($itemKey) > $itemKeyMax) {
					continue;
				}

				$key = $siren.'|'.$itemKey;

				if($cDictionaryItem->offsetExists($key)) {
					continue;
				}

				$eDictionaryItem = new DictionaryItem([
					'status' => DictionaryItem::PENDING,
				]);

				$fw = new \FailWatch();

				$eDictionaryItem->build(self::getPropertiesCreate(), [
					'siren' => $siren,
					'direction' => DictionaryItem::IN,
					'itemKey' => $itemKey,
					'itemName' => $eLine['name'],
					'sellerName' => $sellerName,
				]);

				$fw->validate();

				$cDictionaryItem[$key] = $eDictionaryItem;

			}

		}

		return $cDictionaryItem;

	}

	/**
	 * Rend le nombre d'articles neufs : un article déjà connu garde sa graphie et son classement.
	 */
	public static function createCollection(\Collection $cDictionaryItem): int {

		$created = 0;

		foreach($cDictionaryItem as $eDictionaryItem) {
			$created += self::createIgnore($eDictionaryItem);
		}

		return $created;

	}

	/**
	 * L'article arrive construit par `prepareByInvoicing()`. `add-ignore` et non `create()` : un article déjà
	 * connu garde sa graphie et son classement. Rend 1 pour un article neuf, 0 pour un article déjà connu.
	 */
	public static function createIgnore(DictionaryItem $e): int {

		return DictionaryItem::model()
			->option('add-ignore')
			->insert($e);

	}

	/**
	 * Le geste d'une structure sur un article : la nature qu'elle retient passe avant celle du parc et des
	 * modèles à sa ligne suivante (R15), le geste entre à l'historique, et la nature du parc se recompte
	 * (R17). Accepter apprend comme corriger (R16).
	 *
	 * L'historique arrive posé par l'appelant, qui seul sait ce que l'écran montrait : `natureAfter` est la
	 * nature retenue.
	 */
	public static function learn(DictionaryItemHistory $eDictionaryItemHistory): void {

		DictionaryItemStructureLib::save(new DictionaryItemStructure([
			'item' => $eDictionaryItemHistory['item'],
			'structure' => $eDictionaryItemHistory['structure'],
			'nature' => $eDictionaryItemHistory['natureAfter'],
		]));

		DictionaryItemHistoryLib::create($eDictionaryItemHistory);

		self::synchronizeShared($eDictionaryItemHistory['item']);

	}

	/**
	 * La nature du parc est celle qu'au moins cinq structures retiennent, seule en tête : à égalité aucune
	 * (CL-25), sous cinq aucune (CL-26). Seules votent les fermes installées qui ont accepté le partage de
	 * leurs données, hors captures, et une nature retirée par l'équipe ne revient jamais (CL-38).
	 *
	 * L'article et ses voix sont relus sous verrou : deux structures qui retiennent en même temps se
	 * comptent l'une après l'autre, et la seconde voit la voix de la première, qu'une lecture simple
	 * manquerait sous REPEATABLE READ, l'instantané étant pris dès la lecture des natures.
	 *
	 * Les sous-requêtes sur `structure` lisent l'instantané et ne verrouillent rien : un vote verrouillerait
	 * sinon chaque structure votante, et toute écriture de l'une d'elles, quelle qu'en soit la propriété,
	 * attendrait le recompte d'un article. Un vote dont l'instantané précède un changement de consentement
	 * peut donc compter une voix de trop ou de moins, jusqu'au recompte suivant de l'article.
	 */
	public static function synchronizeShared(DictionaryItem $eDictionaryItem): void {

		$eDictionaryItem = DictionaryItem::model()
			->select(['id', 'natureShared', 'natureRemoved'])
			->whereId($eDictionaryItem)
			->option('for-update')
			->get();

		$cDictionaryItemStructure = DictionaryItemStructure::model()
			->select(['nature'])
			->whereItem($eDictionaryItem)
			->whereStructure('IN', \structure\StructureLib::getInstalledSql())
			->whereStructure('IN', new \structure\StructureModel()->select('id')->whereConsentData(TRUE)->getSql())
			->whereStructure('NOT IN', CompanyLib::getExcludedFromRegisterSql())
			->option('for-update')
			->getCollection();

		$votes = [];

		foreach($cDictionaryItemStructure as $eDictionaryItemStructure) {

			if($eDictionaryItemStructure['nature'] === $eDictionaryItem['natureRemoved']) {
				continue;
			}

			$votes[$eDictionaryItemStructure['nature']] ??= 0;
			$votes[$eDictionaryItemStructure['nature']]++;

		}

		arsort($votes);

		$counts = array_values($votes);

		$natureShared = (
			$counts !== [] and
			$counts[0] >= NatureLib::SHARED_MINIMUM and
			($counts[1] ?? 0) < $counts[0]
		) ? array_key_first($votes) : NULL;

		if($natureShared === $eDictionaryItem['natureShared']) {
			return;
		}

		$eDictionaryItem['natureShared'] = $natureShared;

		self::update($eDictionaryItem, ['natureShared']);

	}

	/**
	 * Une structure qui accorde ou retire son consentement au partage de ses données change le compte de
	 * chaque article qu'elle a retenu : chacun se recompte, dans la transaction de l'écriture du consentement.
	 */
	public static function synchronizeByStructure(\structure\Structure $eStructure): void {

		$cDictionaryItemStructure = DictionaryItemStructure::model()
			->select(['item'])
			->whereStructure($eStructure)
			// Les articles se verrouillent toujours dans le même ordre : deux recomptes croisés ne s'interbloquent pas
			->sort(['item' => SORT_ASC])
			->getCollection();

		foreach($cDictionaryItemStructure as $eDictionaryItemStructure) {
			self::synchronizeShared($eDictionaryItemStructure['item']);
		}

	}

	/**
	 * L'équipe retire la nature du parc d'un article : elle ne lui revient plus, même retenue par une
	 * sixième structure (CL-38), et le parc se recompte sans elle. Les structures qui l'avaient retenue
	 * elles-mêmes la gardent, leur choix vivant dans `DictionaryItemStructure`, que le retrait ne touche pas.
	 *
	 * La garde de `build()` (la nature retirée est celle que montrait la fiche) n'est pas relue sous le
	 * verrou du recompte : si le parc a changé de nature entre-temps, l'équipe retire quand même celle
	 * qu'elle a lue, qu'elle ne voulait plus voir proposée, et le recompte garde la nouvelle.
	 */
	public static function remove(DictionaryItem $e): void {

		$e['natureRemovedAt'] = \Clock::datetime();

		self::updateThenSynchronizeShared($e, fn() => self::update($e, ['natureRemoved', 'natureRemovedAt']));

	}

	/** L'équipe rend à l'article la nature qu'elle avait retirée, qui revient si le parc la retient encore. */
	public static function restore(DictionaryItem $e): void {

		$e['natureRemoved'] = NULL;
		$e['natureRemovedAt'] = NULL;

		self::updateThenSynchronizeShared($e, fn() => self::update($e, ['natureRemoved', 'natureRemovedAt']));

	}

	/**
	 * L'équipe tranche la nature d'un article dont les réponses ne s'accordent pas (R32), posée
	 * par `build()` : elle passe avant celle du parc et des modèles chez les structures qui n'ont rien
	 * retenu. Trancher la nature que l'équipe avait retirée du parc la rétablit (R36), et le parc se
	 * recompte avec ses voix.
	 */
	public static function decide(DictionaryItem $e): void {

		self::updateThenSynchronizeShared($e, fn() => self::updateDecided($e));

	}

	/** L'équipe annule sa décision : l'article revient au parc s'il en a un, sinon au désaccord des modèles (R33, R38). */
	public static function undecide(DictionaryItem $e): void {

		$e['natureDecided'] = NULL;

		self::updateThenSynchronizeShared($e, fn() => self::updateDecided($e));

	}

	// La nature d'avant se lit sous le verrou de la transaction : l'historique la garde, et deux gestes de
	// l'équipe sur le même article s'écrivent l'un après l'autre. Un geste qui ne change rien, un envoi
	// doublé, n'écrit rien.
	private static function updateDecided(DictionaryItem $e): void {

		$eDictionaryItemBefore = DictionaryItem::model()
			->select(['id', 'status', 'ranking', 'natureShared', 'natureDecided', 'natureRemoved'])
			->whereId($e)
			->option('for-update')
			->get();

		if($eDictionaryItemBefore['natureDecided'] === $e['natureDecided']) {
			return;
		}

		$properties = ['natureDecided'];

		if($e['natureDecided'] !== NULL and $e['natureDecided'] === $eDictionaryItemBefore['natureRemoved']) {

			$e['natureRemoved'] = NULL;
			$e['natureRemovedAt'] = NULL;

			$properties[] = 'natureRemoved';
			$properties[] = 'natureRemovedAt';

		}

		self::update($e, $properties);

		// Le geste de l'équipe n'a ni structure ni plan. Avant, la nature que les structures se voyaient
		// proposer et son origine, comme pour leurs propres gestes : celle que l'équipe avait tranchée, celle
		// du parc, ou celle que proposent les réponses des modèles (`ReaderLib::arbitrate()`) s'il y en a une
		$proposed = NatureLib::getProposed($eDictionaryItemBefore);

		DictionaryItemHistoryLib::create(new DictionaryItemHistory([
			'item' => $e,
			'structure' => new \structure\Structure(),
			'plan' => NULL,
			'action' => DictionaryItemHistory::DECIDE,
			'natureOrigin' => match($proposed['origin']) {
				NatureLib::DECIDED => DictionaryItemHistory::DECIDED,
				NatureLib::SHARED => DictionaryItemHistory::SHARED,
				NatureLib::MODELS, NULL => DictionaryItemHistory::MODELS,
			},
			'natureBefore' => $proposed['nature'],
			'natureAfter' => $e['natureDecided'],
		]));

	}

	// Le recompte relit l'article sous verrou : la transaction le tient de l'écriture de l'équipe jusqu'à
	// celle de la nature du parc, pour qu'une structure qui retient au même moment se compte après elle.
	private static function updateThenSynchronizeShared(DictionaryItem $e, \Closure $update): void {

		DictionaryItem::model()->beginTransaction();

		try {

			$update();

			self::synchronizeShared($e);

		} catch(\Throwable $exception) {

			DictionaryItem::model()->rollBack();

			throw $exception;

		}

		DictionaryItem::model()->commit();

	}

	/**
	 * La nature qu'une structure verrait proposée pour l'article sans choix de sa part, écrite en SQL pour
	 * compter tout le parc d'une requête : celle que l'équipe a tranchée, sinon celle du parc tant que
	 * l'équipe ne l'a pas retirée, sinon celle des modèles (`ReaderLib::arbitrateSql()`).
	 * C'est la traduction de `NatureLib::getNature()`, et la veille la reprend pour la part proposée, les
	 * vendeurs généralistes et « Autre, à classer ».
	 */
	public static function getNatureProposedSql(): \Sql {

		return new \Sql('CASE
			WHEN natureDecided IS NOT NULL THEN natureDecided
			WHEN natureShared IS NOT NULL AND NOT (natureShared <=> natureRemoved) THEN natureShared
			ELSE ('.ReaderLib::arbitrateSql().')
		END');

	}

	/** Le chiffre du rail des statistiques, lu à chaque visite. */
	public static function countClassified(): int {

		return DictionaryItem::model()
			->whereStatus('IN', [DictionaryItem::CLASSIFIED, DictionaryItem::DISAGREED])
			->whereDirection(DictionaryItem::IN)
			->count();

	}

	/**
	 * L'écran de veille de l'équipe : le stock classé et sa part proposée, puis ce que les structures
	 * ont fait des natures sur les `WATCH_DAYS` derniers jours, et les cinq listes, chacune avec son
	 * nombre et ses `WATCH_ROWS` premières lignes. Des codes et des nombres : l'Ui nomme les natures.
	 *
	 * Les requêtes lisent leur table entière, et les comptes changés comme les vendeurs généralistes se
	 * chargent entiers pour être comptés, un groupe filtré sur un agrégat ne se comptant qu'en groupant :
	 * le stock est borné par les lignes de factures reçues du parc, une quinzaine de milliers, et la carte
	 * ne s'ouvre que sur demande de l'équipe.
	 */
	public static function getForAdmin(): array {

		return self::getForAdminSummary() + [
			'accountsChanged' => self::getAccountsChanged(self::WATCH_ROWS),
			'naturesChanged' => self::getNaturesChanged(self::WATCH_ROWS),
			'disagreements' => self::getDisagreements(self::WATCH_ROWS),
			'generalists' => self::getGeneralists(self::WATCH_ROWS),
			'unclassified' => self::getUnclassified(self::WATCH_ROWS),
		];

	}

	/**
	 * Ce qu'une décision de l'équipe change sur la carte : la nature proposée de l'article, donc le résumé,
	 * les vendeurs généralistes et « Autre, à classer », et les compteurs des désaccords. Les deux listes
	 * des gestes des structures n'en dépendent pas : elles ne lisent que leurs actions, jamais `DECIDE`.
	 */
	public static function getForAdminDecided(): array {

		return self::getForAdminSummary() + [
			'disagreements' => self::countDisagreements(),
			'generalists' => self::getGeneralists(self::WATCH_ROWS),
			'unclassified' => self::getUnclassified(self::WATCH_ROWS),
		];

	}

	// Le résumé en tête de la carte
	private static function getForAdminSummary(): array {

		$eDictionaryItem = DictionaryItem::model()
			->select([
				'classified' => new \Sql('COUNT(*)', 'int'),
				'proposed' => new \Sql('COUNT('.self::getNatureProposedSql().')', 'int'),
			])
			->whereStatus('IN', [DictionaryItem::CLASSIFIED, DictionaryItem::DISAGREED])
			->whereDirection(DictionaryItem::IN)
			->get();

		$eDictionaryItemHistory = self::getHistoryWatched()
			->select([
				'accepted' => new \Sql('COUNT(IF(action = "'.DictionaryItemHistory::ACCEPT.'", 1, NULL))', 'int'),
				'natureChanged' => new \Sql('COUNT(IF(action = "'.DictionaryItemHistory::NATURE.'" AND natureBefore IS NOT NULL, 1, NULL))', 'int'),
				'accountChanged' => new \Sql('COUNT(IF(action = "'.DictionaryItemHistory::ACCOUNT.'" AND accountNumberProposed IS NOT NULL AND accountNumber <> accountNumberProposed, 1, NULL))', 'int'),
			])
			->get();

		$accepted = $eDictionaryItemHistory['accepted'];
		$natureChanged = $eDictionaryItemHistory['natureChanged'];

		$classified = $eDictionaryItem['classified'];

		return [
			'classified' => $classified,
			'proposedRate' => ($classified > 0) ? 100 * $eDictionaryItem['proposed'] / $classified : NULL,
			'toCheckRate' => ($classified > 0) ? 100 * ($classified - $eDictionaryItem['proposed']) / $classified : NULL,
			// NULL et non zéro sans aucun geste : une part sans dénominateur ne vaut rien
			'acceptedRate' => ($accepted + $natureChanged > 0) ? 100 * $accepted / ($accepted + $natureChanged) : NULL,
			'accountChangedRate' => ($accepted > 0) ? 100 * $eDictionaryItemHistory['accountChanged'] / $accepted : NULL,
		];

	}

	/**
	 * Les comptes changés après une nature acceptée, par nature et par plan : la table de NatureLib que
	 * les structures corrigent.
	 *
	 * @return array{count: int, cDictionaryItemHistory: \Collection}
	 */
	public static function getAccountsChanged(?int $limit): array {

		$cDictionaryItemHistory = self::getHistoryWatched()
			->select([
				'natureAfter', 'plan', 'accountNumberProposed', 'accountNumber',
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
			])
			->whereAction(DictionaryItemHistory::ACCOUNT)
			->where('accountNumberProposed IS NOT NULL')
			->where('accountNumber <> accountNumberProposed')
			->group(['natureAfter', 'plan', 'accountNumberProposed', 'accountNumber'])
			->sort(['structures' => SORT_DESC, 'natureAfter' => SORT_ASC])
			->getCollection();

		return [
			'count' => $cDictionaryItemHistory->count(),
			'cDictionaryItemHistory' => ($limit === NULL) ? $cDictionaryItemHistory : $cDictionaryItemHistory->slice(0, min($limit, $cDictionaryItemHistory->count())),
		];

	}

	/**
	 * Les natures que les structures ont changées, par article : ce que les modèles ou le parc proposaient
	 * et ce qu'elles ont retenu à la place.
	 *
	 * @return array{count: int, cDictionaryItemHistory: \Collection}
	 */
	public static function getNaturesChanged(?int $limit): array {

		$changed = fn(): DictionaryItemHistoryModel => self::getHistoryWatched()
			->whereAction(DictionaryItemHistory::NATURE)
			->where('natureBefore IS NOT NULL');

		return [
			// Un changement de nature écrit toujours la nature retenue, donc aucun groupe n'échappe au compte
			'count' => $changed()
				->select(['count' => new \Sql('COUNT(DISTINCT item, natureBefore, natureAfter)', 'int')])
				->get()['count'],
			'cDictionaryItemHistory' => $changed()
				->select([
					'item' => ['itemName', 'sellerName'],
					'natureBefore', 'natureAfter',
					'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
				])
				->group(['item', 'natureBefore', 'natureAfter'])
				->sort(['structures' => SORT_DESC, 'item' => SORT_DESC])
				->getCollection(0, $limit),
		];

	}

	/**
	 * Les articles dont les réponses ne s'accordent pas (`DictionaryItem::DISAGREED`). Les structures les
	 * voient à vérifier, sauf quand la nature tranchée par l'équipe ou celle du parc les départage. Par
	 * défaut, seuls ceux que l'équipe n'a pas encore tranchés (R35) ; sinon tous, plus ceux qu'elle a
	 * tranchés sans désaccord, qui gardent ainsi une ligne d'où annuler la décision.
	 *
	 * Les fournisseurs, qui titrent les colonnes, l'accompagnent.
	 *
	 * @return array{count: int, remaining: int, all: int, cDictionaryItem: \Collection, suppliers: string[]}
	 */
	public static function getDisagreements(?int $limit, bool $remaining = TRUE): array {

		$counts = self::countDisagreements();

		return [
			'count' => $remaining ? $counts['remaining'] : $counts['all'],
			'cDictionaryItem' => self::whereDisagreement(new DictionaryItemModel(), $remaining)
				->select(self::getDisagreementSelection())
				->sort(['id' => SORT_DESC])
				->getCollection(0, $limit),
			'suppliers' => ReaderLib::getSuppliers(),
		] + $counts;

	}

	/**
	 * Les deux compteurs du filtre de la liste, d'une seule lecture.
	 *
	 * @return array{remaining: int, all: int}
	 */
	public static function countDisagreements(): array {

		$eDictionaryItem = self::whereDisagreement(new DictionaryItemModel(), FALSE)
			->select([
				'all' => new \Sql('COUNT(*)', 'int'),
				'remaining' => new \Sql('COUNT(IF(natureDecided IS NULL, 1, NULL))', 'int'),
			])
			->get();

		return [
			'remaining' => $eDictionaryItem['remaining'],
			'all' => $eDictionaryItem['all'],
		];

	}

	/** La ligne d'un article dans la liste des désaccords, relue après une décision de l'équipe. */
	public static function getDisagreement(DictionaryItem $e): DictionaryItem {

		return DictionaryItem::model()
			->select(self::getDisagreementSelection())
			->whereId($e)
			->get();

	}

	private static function getDisagreementSelection(): array {

		return ['id', 'itemName', 'sellerName', 'status', 'ranking', 'natureShared', 'natureDecided'];

	}

	// Un article tranché n'est plus « à trancher », même si ses réponses restent en désaccord : seule la
	// liste entière le garde
	private static function whereDisagreement(DictionaryItemModel $mDictionaryItem, bool $remaining): DictionaryItemModel {

		$mDictionaryItem->whereDirection(DictionaryItem::IN);

		if($remaining) {
			return $mDictionaryItem
				->whereStatus(DictionaryItem::DISAGREED)
				->whereNatureDecided(NULL);
		} else {
			return $mDictionaryItem->where('(status = '.$mDictionaryItem->format(DictionaryItem::DISAGREED).' OR natureDecided IS NOT NULL)');
		}

	}

	/**
	 * Les vendeurs dont les articles couvrent au moins `GENERALIST_NATURES` natures proposées : pour eux,
	 * le vendeur ne dit rien de l'achat, et seul le libellé le classe. Un article sans nature proposée ne
	 * compte pas (décision du 21/10).
	 *
	 * @return array{count: int, cDictionaryItem: \Collection}
	 */
	public static function getGeneralists(?int $limit): array {

		$cDictionaryItem = DictionaryItem::model()
			->select([
				'siren',
				'sellerName' => new \Sql('MIN(sellerName)'),
				'natures' => new \Sql('COUNT(DISTINCT '.self::getNatureProposedSql().')', 'int'),
				'items' => new \Sql('COUNT(*)', 'int'),
			])
			->whereDirection(DictionaryItem::IN)
			->group('siren')
			->having('natures >= '.self::GENERALIST_NATURES)
			->sort(['natures' => SORT_DESC, 'items' => SORT_DESC])
			->getCollection();

		return [
			'count' => $cDictionaryItem->count(),
			'cDictionaryItem' => ($limit === NULL) ? $cDictionaryItem : $cDictionaryItem->slice(0, min($limit, $cDictionaryItem->count())),
		];

	}

	/**
	 * Les articles proposés en « Autre, à classer », dont aucune structure ne peut rien faire sans les
	 * classer elle-même.
	 *
	 * @return array{count: int, cDictionaryItem: \Collection}
	 */
	public static function getUnclassified(?int $limit): array {

		$unclassified = fn(): DictionaryItemModel => new DictionaryItemModel()
			->whereDirection(DictionaryItem::IN)
			->where(self::getNatureProposedSql(), NatureLib::AUTRE_A_CLASSER);

		return [
			'count' => $unclassified()->count(),
			'cDictionaryItem' => $unclassified()
				->select(['id', 'itemName', 'sellerName'])
				->sort(['id' => SORT_DESC])
				->getCollection(0, $limit),
		];

	}

	/**
	 * La fiche d'un article : ce que les modèles ont répondu, la nature proposée et son origine, et ce que
	 * chaque structure a retenu, nommée pour que l'équipe ouvre sa fiche d'administration.
	 */
	public static function getForAdminSheet(DictionaryItem $e): DictionaryItem {

		$e = DictionaryItem::model()
			->select(DictionaryItem::getSelection())
			->whereId($e)
			->get();

		if($e->empty()) {
			return $e;
		}

		$e['cDictionaryItemStructure'] = DictionaryItemStructure::model()
			->select([
				'structure' => ['name', 'membership'],
				'nature', 'updatedAt'
			])
			->whereItem($e)
			->whereStructure('NOT IN', CompanyLib::getExcludedFromRegisterSql())
			->sort(['updatedAt' => SORT_ASC])
			->getCollection();

		\structure\StructureLib::fillAdminNames($e['cDictionaryItemStructure']->getColumnCollection('structure'));

		// Les décisions de l'équipe, dans l'ordre où elles ont été prises (R33)
		$e['cDictionaryItemHistory'] = DictionaryItemHistory::model()
			->select([
				'natureBefore', 'natureAfter', 'createdAt',
				'createdBy' => ['firstName', 'lastName'],
			])
			->whereItem($e)
			->whereAction(DictionaryItemHistory::DECIDE)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$e['proposed'] = NatureLib::getProposed($e);

		// Le compte que chaque plan donne à la nature proposée, ou à chacune des natures en désaccord
		$natures = ($e['proposed']['nature'] !== NULL) ? [$e['proposed']['nature']] : $e['proposed']['natures'];
		$e['accounts'] = [];
		$e['hasAccounts'] = FALSE;

		foreach([\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::ASSOCIATION] as $plan) {
			$accounts = NatureLib::getTableAccounts($plan);
			$e['accounts'][$plan] = array_values(array_unique(array_filter(array_map(fn(string $nature) => $accounts[$nature], $natures))));
			$e['hasAccounts'] = ($e['hasAccounts'] or $e['accounts'][$plan] !== []);
		}

		// Ce qui manque à la nature la plus retenue pour devenir celle du parc, et ce qui fait celle du parc.
		// Les voix d'une nature retirée ne comptent pas, comme dans `synchronizeShared()` : elle ne revient jamais
		$retained = array_count_values($e['cDictionaryItemStructure']->getColumn('nature'));
		$retainedEligible = array_diff_key($retained, [(string)$e['natureRemoved'] => TRUE]);
		$e['retainedMost'] = ($retainedEligible === []) ? 0 : max($retainedEligible);
		$e['retainedProposed'] = $retained[$e['proposed']['nature'] ?? ''] ?? 0;

		return $e;

	}

	// Les gestes des structures que la veille compte : ceux des `WATCH_DAYS` derniers jours, hors du décor,
	// de la formation et des captures, qui ne sont pas un usage du produit
	private static function getHistoryWatched(): DictionaryItemHistoryModel {

		return new DictionaryItemHistoryModel()
			->whereCreatedAt('>=', date('Y-m-d 00:00:00', \Clock::shift('-'.self::WATCH_DAYS.' days')))
			->whereStructure('NOT IN', CompanyLib::getExcludedFromRegisterSql());

	}

	/**
	 * Le consommateur de la file. `$classify` remplace le classement dans les tests, avec la signature de
	 * `ReaderLib::classify()`.
	 *
	 * Aucune transaction : sur toute exception, report compris, la file défait la transaction ouverte, et
	 * avec elle des réponses déjà reçues et payées. Chaque réponse s'écrit donc seule, dès son arrivée.
	 *
	 * Un fournisseur en panne ne laisse pas son entrée dans `ranking` et n'empêche pas les autres de
	 * répondre : la tâche est ensuite reportée du délai par défaut de la file. Une poussée pendant que la
	 * tâche tourne est perdue (`TaskLib::upsert()` ne ravive qu'une tâche en attente ou en échec) : la file
	 * se vide donc en relisant les articles en attente à chaque lot, et le cron `company/cron/dictionaryItem`
	 * sert de filet.
	 */
	public static function classifyByTask(\queue\Task $eTask, ?\Closure $classify = NULL): void {

		$deadline = \Clock::timestamp() + self::DURATION;

		$classify ??= ReaderLib::classify(...);

		$suppliers = ReaderLib::getSuppliers();

		// Sans fournisseur, aucun article ne recevrait de réponse et tous passeraient classés sans elle
		if($suppliers === []) {
			throw new ReaderMissingException('suppliers');
		}

		// Les articles qu'un fournisseur a refusé de classer deux fois de suite : ils comptent comme répondus
		// par lui, sans entrée, pour ne pas tourner sans fin dans la file.
		$skipped = array_fill_keys($suppliers, []);

		while(\Clock::timestamp() < $deadline) {

			$cDictionaryItem = DictionaryItem::model()
				->select(['id', 'itemName', 'sellerName', 'ranking'])
				->whereStatus(DictionaryItem::PENDING)
				->sort(['id' => SORT_ASC])
				->getCollection(0, self::BATCH, 'id');

			if($cDictionaryItem->empty()) {
				return;
			}

			$failed = [];

			foreach($suppliers as $supplier) {

				// Sans clone : la réponse posée sur l'article par classifyCollection() doit se lire plus bas
				// pour décider qu'il est classé.
				$cDictionaryItemAsked = $cDictionaryItem->find(fn(DictionaryItem $eDictionaryItem) => (
					self::hasAnswer($eDictionaryItem, $supplier) === FALSE and
					in_array($eDictionaryItem['id'], $skipped[$supplier], TRUE) === FALSE
				), clone: FALSE);

				if($cDictionaryItemAsked->empty()) {
					continue;
				}

				try {
					$skipped[$supplier] = array_merge($skipped[$supplier], self::classifyCollection($cDictionaryItemAsked, $supplier, $classify, $deadline));
				} catch(DictionaryItemModelException) {
					$failed[] = $supplier;
				}

			}

			foreach($cDictionaryItem as $eDictionaryItem) {

				$answered = TRUE;

				foreach($suppliers as $supplier) {

					if(
						self::hasAnswer($eDictionaryItem, $supplier) === FALSE and
						in_array($eDictionaryItem['id'], $skipped[$supplier], TRUE) === FALSE
					) {
						$answered = FALSE;
					}

				}

				if($answered) {

					$eDictionaryItem['status'] = ReaderLib::disagrees($eDictionaryItem['ranking'] ?? []) ? DictionaryItem::DISAGREED : DictionaryItem::CLASSIFIED;
					$eDictionaryItem['classifiedAt'] = \Clock::datetime();

					self::update($eDictionaryItem, ['status', 'classifiedAt']);

				}

			}

			if($failed !== []) {
				throw new \queue\TaskPostponed('Dictionary items left unclassified by '.implode(', ', $failed));
			}

		}

		if(DictionaryItem::model()->whereStatus(DictionaryItem::PENDING)->exists()) {
			throw new \queue\TaskPostponed('Dictionary items still pending after '.self::DURATION.' seconds', 1);
		}

	}

	private static function hasAnswer(DictionaryItem $eDictionaryItem, string $supplier): bool {

		foreach($eDictionaryItem['ranking'] ?? [] as $entry) {

			if($entry['supplier'] === $supplier) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Un classement des articles par `$supplier`, puis un second pour ceux dont la réponse manque ou a été
	 * refusée par `build()` (nature hors de la liste, confiance inconnue). Chaque réponse acceptée s'ajoute
	 * aussitôt à `ranking`, une ligne à la fois, et se pose sur l'article de l'appelant.
	 *
	 * Un classement qui lève est une panne du fournisseur : elle lève `DictionaryItemModelException`, et la
	 * tâche est reportée au lieu de classer les articles sans réponse. Une installation sans classement lève
	 * `ReaderMissingException`, que la file ne reporte pas.
	 *
	 * @return int[] les ids des articles restés sans réponse acceptée après les deux appels
	 */
	private static function classifyCollection(\Collection $cDictionaryItem, string $supplier, \Closure $classify, int $deadline): array {

		$expected = $cDictionaryItem->getIds();

		for($attempt = 0; $attempt < 2 and $expected !== []; $attempt++) {

			$items = [];

			foreach($expected as $id) {
				$items[$id] = [
					'sellerName' => $cDictionaryItem[$id]['sellerName'],
					'itemName' => $cDictionaryItem[$id]['itemName'],
				];
			}

			// Le message d'un fournisseur peut citer ce qu'on lui a envoyé : seul son nom sort d'ici
			try {
				$answers = $classify($supplier, $items, $deadline);
			} catch(ReaderMissingException $e) {
				throw $e;
			} catch(\Exception) {
				throw new DictionaryItemModelException($supplier);
			}

			foreach($answers as $answer) {

				// La forme est bornée, pas l'index : un index hors du lot, ou déjà accepté, est ignoré
				if(in_array($answer['id'], $expected, TRUE) === FALSE) {
					continue;
				}

				$eDictionaryItem = new DictionaryItem(['id' => $answer['id']]);

				$fw = new \FailWatch();

				$eDictionaryItem->build(['ranking'], [
					'ranking' => array_merge($cDictionaryItem[$answer['id']]['ranking'] ?? [], [[
						'supplier' => $supplier,
						'nature' => $answer['nature'],
						'confidence' => $answer['confidence'],
					]]),
				]);

				try {
					$fw->validate();
				} catch(\FailAction) {
					continue;
				}

				self::update($eDictionaryItem, ['ranking']);

				$cDictionaryItem[$answer['id']]['ranking'] = $eDictionaryItem['ranking'];

				$expected = array_values(array_diff($expected, [$answer['id']]));

			}

		}

		return $expected;

	}

}

class DictionaryItemModelException extends \Exception {
}
?>
