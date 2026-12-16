<?php
namespace amap;

class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	/** Ce que le formulaire de création de l'AMAP construit (`buildForStructure()`). */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['day'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['day'];
	}

	/**
	 * Les quatre bornes de la fenêtre de commande. ⚠️ L'ordre compte : l'étape `consistency` de
	 * `orderEndTime` (`Configuration::properties()`) lit les trois autres bornes de la fenêtre, qui
	 * doivent donc être construites avant elle.
	 */
	public static function getPropertiesWindow(): array {
		return ['orderStartDays', 'orderStartTime', 'orderEndDays', 'orderEndTime'];
	}

	/**
	 * Ce que le panneau « La prise des commandes » construit, sur une AMAP qui règle sa fenêtre
	 * (`Configuration::acceptUpdateWindow()`) : les quatre bornes boutique en ligne allumée, la fin
	 * seule boutique éteinte, où l'ouverture n'ouvre rien et ne se montre pas
	 * (`ConfigurationUi::updateWindow()`). L'ouverture suit alors la fin (`prepareOrderStart()`).
	 */
	public static function getPropertiesWindowPanel(Configuration $eConfiguration): array {

		if($eConfiguration->hasFeature('shop')) {
			return self::getPropertiesWindow();
		}

		return ['orderEndDays', 'orderEndTime'];

	}

	/**
	 * La fin construite seule, l'ouverture recule d'un jour derrière elle quand la fin la rejoint, à
	 * son heure. Chaque date de boutique porte les deux bornes et refuse une fermeture qui précède son
	 * ouverture (`shop\Date::orderEndAt.consistency`), boutique éteinte comme allumée : la fenêtre
	 * reste donc juste pour la pose des dates, et au rallumage de la boutique, qui la montre entière
	 * sans rien refuser. Une ouverture reculée ne borne aucun contrat de plus
	 * (`Configuration::getOrderStartDaysBound()`), un délai n'étant borné que par une ouverture plus
	 * proche que lui.
	 *
	 * @return list<string> Les propriétés à écrire, l'ouverture comprise quand elle a reculé.
	 */
	public static function prepareOrderStart(Configuration $eConfiguration, array $properties): array {

		if(
			in_array('orderStartDays', $properties, TRUE) or
			$eConfiguration->isOrderStartBefore($eConfiguration['orderEndDays'], $eConfiguration['orderEndTime'])
		) {
			return $properties;
		}

		$eConfiguration['orderStartDays'] = $eConfiguration['orderEndDays'] + 1;

		return [...$properties, 'orderStartDays'];

	}

	/**
	 * Ce que la page Cotisation construit. ⚠️ L'ordre compte : l'IBAN et le libellé lisent les moyens
	 * acceptés, qui doivent donc être construits avant eux.
	 */
	public static function getPropertiesMembership(): array {
		return ['membershipPer', 'membershipRenewAt', 'membershipRenewDate', 'membershipPaidOn', 'membershipMethods', 'membershipCheckOrder', 'membershipIban', 'membershipTransferLabel', 'emailMembership', 'emailMembershipDays'];
	}

	/**
	 * Les moyens que la cotisation peut accepter, ceux que l'AMAP encaisse elle-même, dans l'ordre où
	 * elle les range. Ni la cagnotte, qui règle des souscriptions, ni les moyens en ligne, que le
	 * formulaire n'ouvre pas, ni l'effet de commerce (`SubscriptionPaymentLib::isMethodAccepted()`).
	 * Même réduction que pour les moyens d'un contrat (`ContractLib::prepareSettings()`).
	 */
	public static function getMembershipMethodsAvailable(\structure\Structure $eStructure): \Collection {

		return \payment\MethodLib::getByStructure($eStructure, FALSE)
			->find(fn(\payment\Method $eMethod) => (
				$eMethod['fqn'] !== \payment\MethodLib::WALLET and
				SubscriptionPaymentLib::isMethodAccepted($eMethod)
			));

	}

	public static function prepareMembership(Configuration $eConfiguration): void {

		$eConfiguration->expects(['amap']);

		$eConfiguration['cPaymentMethodAvailable'] = self::getMembershipMethodsAvailable($eConfiguration['amap']);

		// Le virement et le chèque se reconnaissent à la clé de leur moyen, `membershipMethods` ne
		// portant que des identifiants : le premier ouvre l'IBAN et le libellé, le second l'ordre.
		$eConfiguration['eMethodTransfer'] = new \payment\Method();
		$eConfiguration['eMethodCheck'] = new \payment\Method();

		foreach($eConfiguration['cPaymentMethodAvailable'] as $eMethod) {

			if($eMethod['fqn'] === \payment\MethodLib::TRANSFER) {
				$eConfiguration['eMethodTransfer'] = $eMethod;
			} else if($eMethod['fqn'] === \payment\MethodLib::CHECK) {
				$eConfiguration['eMethodCheck'] = $eMethod;
			}

		}

	}

	/**
	 * Les moyens acceptés de la cotisation, tels que le formulaire public les propose. Un moyen que
	 * l'AMAP a retiré depuis ne se propose plus.
	 */
	public static function getMembershipMethods(Configuration $eConfiguration): \Collection {

		$eConfiguration->expects(['amap', 'membershipMethods']);

		return self::getMembershipMethodsAvailable($eConfiguration['amap'])
			->find(fn(\payment\Method $eMethod) => in_array($eMethod['id'], $eConfiguration['membershipMethods'], TRUE));

	}

	/**
	 * Les moyens que le bureau choisit en enregistrant une adhésion : les moyens acceptés, ou tous ceux
	 * que la cotisation peut accepter quand aucun ne l'est : l'AMAP n'en a coché aucun, ou ceux qu'elle a
	 * cochés ne sont plus actifs (`getMembershipMethods()` ne garde que les moyens actifs). Sans moyen accepté, l'adhérent
	 * n'a aucun moyen imposé, mais le bureau a bien reçu un chèque ou des espèces, et le règlement
	 * attendu de la vente exige un moyen. La liste ne vaut que pour la création : « Changer le moyen »
	 * et « Marquer payées » gardent les seuls moyens acceptés (`MembershipLib::fillPay()`), et une
	 * cotisation enregistrée avec un moyen a son règlement attendu, donc sa boite dans l'historique de la
	 * fiche de l'adhérent (`MembershipUi::getPaymentCell()`, que rend `MembershipUi::getHistory()`).
	 */
	public static function getMembershipMethodsOffice(Configuration $eConfiguration): \Collection {

		$cMethod = self::getMembershipMethods($eConfiguration);

		if($cMethod->empty()) {
			return self::getMembershipMethodsAvailable($eConfiguration['amap']);
		}

		return $cMethod;

	}

	/**
	 * Les réglages de la cotisation et ses tarifs, d'un seul geste. La transaction couvre les deux
	 * tables : `Module::beginTransaction()` s'empile par serveur et non par modèle, donc celle de
	 * `MembershipPriceLib::synchronize()` s'y imbrique sans second `BEGIN`.
	 */
	public static function updateMembership(Configuration $eConfiguration, \Collection $cMembershipPrice): void {

		Configuration::model()->beginTransaction();

			self::update($eConfiguration, self::getPropertiesMembership());

			MembershipPriceLib::synchronize($eConfiguration['amap'], $cMembershipPrice);

		Configuration::model()->commit();

	}

	/**
	 * Le jour de distribution, que l'AMAP choisit dans le formulaire de sa création, construit sur sa
	 * configuration avant que la structure ne s'écrive : le `FailWatch` de la page arrête les deux
	 * ensemble. `createForStructure()` l'écrit.
	 */
	public static function buildForStructure(\structure\Structure $eStructure, array $input): void {

		if($eStructure->isAmap() === FALSE) {
			return;
		}

		$eStructure['eConfigurationAmap'] = new Configuration();
		$eStructure['eConfigurationAmap']->build(self::getPropertiesCreate(), $input, new \PropertyList('create'));

	}

	/**
	 * `$day` est celui que le formulaire de création a construit. Une AMAP née d'un script ou d'un test
	 * naît sans, et le bureau le choisit dans Paramètres.
	 */
	public static function createForStructure(\structure\Structure $eStructure, ?string $day = NULL): void {

		Configuration::model()->beginTransaction();

			$e = new Configuration([
				'amap' => $eStructure,
				'day' => $day,
				'features' => Configuration::FEATURES_DEFAULT,
				'featuresDefaultAt' => \Clock::datetime(),
				// L'observateur d'amap passe avant celui de selling, les packages d'un événement tournant
				// dans l'ordre alphabétique (`package.c.php`) : la configuration des ventes n'existe pas
				// encore, la cotisation prend la TVA qu'elle recevra
				'membershipProduct' => self::createMembershipProduct($eStructure, \product\ProductSetting::getStartVat($eStructure))
			] + Configuration::ORDER_WINDOW_DEFAULT);

			try {
				parent::create($e);
			} catch(\DuplicateException $exception) {
				Configuration::model()->rollBack();
				throw $exception;
			}

			self::createShop($eStructure);

		Configuration::model()->commit();

		self::forget($eStructure);

	}

	/**
	 * La boutique de l'AMAP naît avec elle, comme le produit de la cotisation ci-dessus : le calendrier
	 * des distributions s'y adosse date par date (`amap\Distribution.shopDate`), et l'AMAP n'en ouvre
	 * jamais de seconde (`shop\Shop::acceptCreateShared()`). La créer au premier « Poser les dates »
	 * obligerait chaque lot suivant à répéter « si elle est vide, la créer ».
	 *
	 * ⚠️ `fqn` est UNIQUE sur tout le parc, et `ShopLib::create()` traduit un doublon en
	 * `Shop::fail('fqn.duplicate')`, qui n'a aucun champ où s'afficher quand personne n'a saisi
	 * d'adresse : l'unicité se fabrique avant l'insertion.
	 *
	 * ⚠️ L'appel s'exécute sous deux transactions ouvertes : celle de `createForStructure()` ci-dessus,
	 * elle-même ouverte sous celle de `StructureLib::create()`. `Module::rollBack()` ne dépile pas un
	 * niveau, il remet la pile à zéro et annule tout ce que la connexion a ouvert
	 * (`framework/core/Module.php`, `rollBack()`) : une annulation rattrapée ici, ou dans le `catch`
	 * ci-dessus, défait la création de la structure entière et pas seulement la boutique. D'où
	 * l'unicité fabriquée avant l'insertion plutôt qu'un doublon rattrapé après.
	 */
	public static function createShop(\structure\Structure $eStructure): \shop\Shop {

		$eStructure->expects(['id', 'name', 'legalEmail']);

		$eShop = new \shop\Shop([
			'structure' => $eStructure,
			'name' => $eStructure['name'],
			'fqn' => \shop\ShopLib::prepareFqn($eStructure['id'].'-'.toFqn($eStructure['name'])),
			'type' => \shop\Shop::PRIVATE,
			'email' => $eStructure['legalEmail'],
			'shared' => TRUE
		]);

		\shop\ShopLib::create($eShop);

		return $eShop;

	}

	/**
	 * Le produit vendu par une cotisation, `SPECIAL` comme les frais de livraison : il ne se modifie
	 * pas depuis le catalogue, les montants vivent dans les tarifs (`MembershipPrice`).
	 */
	public static function createMembershipProduct(\structure\Structure $eStructure, int $vat): \product\Product {

		$eProduct = new \product\Product([
			'name' => MembershipUi::getProductName(),
			'structure' => $eStructure,
			'profile' => \product\Product::SERVICE,
			'unit' => NULL,
			'private' => TRUE,
			'pro' => FALSE,
			'vat' => $vat,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'status' => \product\Product::SPECIAL,
			'discountable' => FALSE,
			'duplicateOf' => new \product\Product()
		]);

		\product\ProductLib::create($eProduct);

		return $eProduct;

	}

	/**
	 * Le point d'écriture du premier bloc de la page des permanences : la liste des postes du collectif,
	 * et le report facultatif de cette liste sur les distributions à venir. Les deux réglages
	 * d'inscription partent de l'autre bouton et n'écrivent qu'une colonne, donc par la chaîne du
	 * cadriciel.
	 *
	 * ⚠️ La liste se pose sur l'élément avant l'appel : `Module::model()->update()` lit la valeur
	 * **sur l'élément** et n'écrit rien dans celui de l'appelant.
	 *
	 * `duties` n'est pas dans `getPropertiesUpdate()`, qui gouverne `build()` : l'y mettre ouvrirait
	 * `/amap/configuration:doUpdate` à un JSON posté brut, alors que la liste arrive ici déjà jugée
	 * ligne à ligne par `DutyLib::prepareTemplate()`. `formFields` en est absent pour la même raison.
	 *
	 * La transaction couvre les deux tables : `Module::beginTransaction()` s'empile **par serveur** et
	 * non par modèle (`framework/core/Module.php:1866-1878`), donc le `Duty::model()->beginTransaction()`
	 * de `synchronizeUpcoming()` et de `renameUpcoming()` s'y imbrique sans second `BEGIN`.
	 *
	 * Une ligne renommée renomme les postes à venir avec ou sans le report (`DutyLib::renameUpcoming()`) :
	 * la case aligne tout le reste, le nom suit toujours. La liste d'avant, qui dit quels anciens noms
	 * sont légitimes (`DutyLib::getRenames()`), se relit sous verrou : deux enregistrements rapprochés
	 * la liraient sinon chacun avant que l'autre n'écrive. Un formulaire ouvert sur une autre liste est
	 * refusé sans rien écrire : `$fingerprint` est l'empreinte de la liste qu'il montrait
	 * (`DutyLib::getFingerprint()`), comparée à celle de la liste relue, et l'appelant valide son
	 * `FailWatch` après l'appel.
	 *
	 * `$cPoint` est la liste des points de l'AMAP, celle que `prepareTemplate()` a reçue.
	 */
	public static function updateDuties(Configuration $eConfiguration, array $lines, string $fingerprint, \Collection $cPoint, \Collection $cDistribution, bool $report): void {

		Configuration::model()->beginTransaction();

			$eConfigurationBefore = Configuration::model()
				->select(['duties'])
				->whereId($eConfiguration)
				->getForUpdate();

			// Pas de `return` avant le `commit()` : il laisserait le compteur de transactions à 1 et le
			// COMMIT ne partirait jamais. Le refus n'écrit rien, et c'est l'appelant qui l'arrête.
			if(DutyLib::getFingerprint($eConfigurationBefore, $cPoint) !== $fingerprint) {

				Duty::fail('listChanged');

			} else {

				$renames = DutyLib::getRenames($lines, DutyLib::getTemplate($eConfigurationBefore, $cPoint), $cPoint);

				// L'ancien nom ne sert qu'à cet enregistrement : la liste garde ce que `getTemplate()` relit.
				$eConfiguration['duties'] = array_map(fn(array $line) => [
					'name' => $line['name'],
					'places' => $line['places'],
					'point' => $line['point']
				], $lines);

				self::update($eConfiguration, ['duties']);

				if($report) {
					DutyLib::synchronizeUpcoming($cDistribution, $lines, $renames);
				} else if($renames !== []) {
					DutyLib::renameUpcoming($cDistribution, $lines, $renames);
				}

			}

		Configuration::model()->commit();

	}

	/**
	 * Les champs facultatifs que le collectif ouvre, réduits à la liste fermée du module et rangés
	 * dans l'ordre où le formulaire les affiche.
	 *
	 * La règle vit ici et non dans la page qui la déclenche : `formFields` est un json, que `build()`
	 * ne juge pas clé par clé, et tout ce qui l'écrit doit passer par la même borne : le décor comme
	 * une API à venir. Même partage que `DutyLib::prepareTemplate()` pour la liste des postes.
	 */
	public static function prepareFormFields(array $input): array {

		return array_values(array_filter(MembershipRequest::FIELDS, function(string $field) use($input) {

			$value = $input[$field] ?? NULL;

			// Une valeur qu'un POST forgé imbrique (`formFields[address][]`) n'est pas scalaire, et la
			// comparer lèverait un `Array to string conversion` dans le corps de la réponse.
			return (is_scalar($value) and (int)$value === 1);

		}));

	}

	/**
	 * Ouvre ou ferme un champ du formulaire sans toucher aux deux autres.
	 *
	 * La liste se relit sous verrou et non sur l'élément de la page : deux bascules rapprochées partent
	 * en deux requêtes, chacune lue avant que l'autre n'écrive, et la seconde reposerait la liste
	 * d'avant la première. L'étape `toggle` de `Configuration::properties()` recompose ensuite à
	 * partir de cette ligne relue. La charte se relit avec elle : l'étape `charter` refuse d'allumer
	 * son interrupteur sans texte ni PDF, et l'un comme l'autre se retirent par un autre geste.
	 */
	public static function updateFormField(Configuration $eConfiguration, array $input): void {

		Configuration::model()->beginTransaction();

			$eConfigurationLocked = Configuration::model()
				->select(['formFields', 'charter', 'charterFile'])
				->whereId($eConfiguration)
				->getForUpdate();

			$eConfiguration['formFields'] = $eConfigurationLocked['formFields'];
			$eConfiguration['charter'] = $eConfigurationLocked['charter'];
			$eConfiguration['charterFile'] = $eConfigurationLocked['charterFile'];

			// `ok()` et non `validate()` : celui-ci lèverait dans la transaction ouverte, dont le compteur
			// resterait à 1 sans que le COMMIT parte. L'appelant conclut par le sien.
			$fw = new \FailWatch();

			$eConfiguration->build(['formFields'], $input);

			if($fw->ok()) {
				self::update($eConfiguration, ['formFields']);
			}

		Configuration::model()->commit();

	}

	/**
	 * Remet une étape de la mise en route à plus tard, sans toucher à l'autre.
	 *
	 * La liste se relit sous verrou, comme les champs du formulaire (`updateFormField()`) : deux remises
	 * rapprochées partent en deux requêtes, et la seconde reposerait la liste d'avant la première.
	 */
	public static function postponeStart(Configuration $eConfiguration, array $input): void {

		Configuration::model()->beginTransaction();

			$eConfigurationLocked = Configuration::model()
				->select(['startPostponed'])
				->whereId($eConfiguration)
				->getForUpdate();

			$eConfiguration['startPostponed'] = $eConfigurationLocked['startPostponed'];

			// `ok()` et non `validate()`, pour la même raison que dans `updateFormField()`.
			$fw = new \FailWatch();

			$eConfiguration->build(['startPostponed'], $input);

			if($fw->ok()) {
				self::update($eConfiguration, ['startPostponed']);
			}

		Configuration::model()->commit();

	}

	/** Les étapes remises reviennent toutes : le bloc retrouve sur le tableau de bord ce qui reste à faire. */
	public static function resumeStart(Configuration $eConfiguration): void {

		$eConfiguration['startPostponed'] = [];

		self::update($eConfiguration, ['startPostponed']);

	}

	/**
	 * Joint un PDF à la charte, à la place de celui qui l'était.
	 *
	 * Le type se lit dans le contenu et non dans le nom ni dans le type annoncé par le navigateur,
	 * que l'envoi choisit. L'ancien fichier n'est pas effacé ici : plus rien ne porte son hash, et le
	 * nettoyage de nuit des médias (`CleanLib`) le retire.
	 */
	public static function uploadCharterFile(Configuration $eConfiguration, string $content): void {

		$eConfiguration->expects(['id', 'amap', 'charterFile']);

		if(strlen($content) > \media\MediaSetting::MAX_ATTACHMENT_SIZE * 1024 * 1024) {
			\Fail::log('media\\attachmentSize');
			return;
		}

		if(\media\UtilLib::detectFileType($content) !== 'pdf') {
			Configuration::fail('charterFile.type');
			return;
		}

		$hash = NULL;
		new CharterLib()->send($eConfiguration, $hash, $content, 'pdf');

		self::forget($eConfiguration['amap']);

	}

	/**
	 * Retire le PDF joint, sauf quand il porte seul la charte que le formulaire demande : le retirer
	 * ramènerait l'état que l'interrupteur refuse, comme le texte vidé à côté de lui.
	 */
	public static function deleteCharterFile(Configuration $eConfiguration): void {

		$eConfiguration->expects(['id', 'amap', 'charterFile', 'charter', 'formFields']);

		if(
			$eConfiguration['charter'] === NULL and
			in_array(MembershipRequest::FIELD_CHARTER, $eConfiguration['formFields'], TRUE)
		) {
			Configuration::fail('charterFile.required');
			return;
		}

		new CharterLib()->delete($eConfiguration);

		self::forget($eConfiguration['amap']);

	}

	/**
	 * L'AMAP a-t-elle un contrat en commande par date ouvert ou en brouillon qui prend encore des
	 * commandes : sa fermeture vient de la fenêtre de l'AMAP, que le bureau règle alors même boutique
	 * éteinte (`Configuration::acceptUpdateWindow()`). Un contrat archivé, fini ou figé ne prend plus
	 * de commandes (`ContractLib::getAmapIdsWithOrders()`), la fenêtre ne le concerne plus.
	 */
	public static function fillOrdersByDate(Configuration $eConfiguration): void {

		$eConfiguration->expects(['amap']);

		$eConfiguration['ordersByDate'] = (ContractLib::getAmapIdsWithOrders([$eConfiguration['amap']['id']], [Contract::DRAFT, Contract::OPEN]) !== []);

	}

	protected static function getConfProperty(): string {
		return 'amap';
	}

	/**
	 * Le point de retrait qu'une distribution neuve reçoit, seul, parmi les points actifs de l'AMAP
	 * (`DistributionLib::getCollectionPoints()`). Sans choix du bureau, ou quand le point choisi a été
	 * supprimé depuis, c'est le premier créé : les identifiants suivent l'ordre de création, quand
	 * `$cPoint` est rangé par nom. Vide sur une AMAP sans point actif.
	 */
	public static function getPointDefault(Configuration $eConfiguration, \Collection $cPoint): \shop\Point {

		$eConfiguration->expects(['pointDefault']);

		// La méthode reçoit toute collection de points, quel que soit son index : le point se cherche.
		if($eConfiguration['pointDefault']->notEmpty()) {

			$ePointChosen = $cPoint->find(fn(\shop\Point $ePoint) => $ePoint->is($eConfiguration['pointDefault']), limit: 1, default: new \shop\Point());

			if($ePointChosen->notEmpty()) {
				return $ePointChosen;
			}

		}

		$ePointFirst = new \shop\Point();

		foreach($cPoint as $ePoint) {

			if($ePointFirst->empty() or $ePoint['id'] < $ePointFirst['id']) {
				$ePointFirst = $ePoint;
			}

		}

		return $ePointFirst;

	}

	/**
	 * Une structure sans ligne n'est pas une AMAP : elle n'a aucun réglage, pas même ceux du schéma, et
	 * l'élément vide le dit (la page de configuration rend 404, `notEmpty()` répond « est une AMAP »).
	 */
	public static function readByStructure(\structure\Structure $eStructure): Configuration {

		return Configuration::model()
			->select(Configuration::getSelection())
			->whereAmap($eStructure)
			->get();

	}

}
?>
