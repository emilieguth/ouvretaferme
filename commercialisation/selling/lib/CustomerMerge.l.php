<?php
namespace selling;

/**
 * Réunir deux fiches client d'une même structure en une seule.
 *
 * La fiche conservée reçoit tout l'historique, la fiche absorbée reste en base, inactive, et
 * pointe vers elle par `mergedTo`. Rien n'est supprimé et rien ne défait une fusion : décision de
 * l'utilisateur du 2026-09-05, « la fusion n'est pas réversible ».
 */
class CustomerMergeLib {

	use \Notifiable;

	/**
	 * Les propriétés que la composition champ par champ ne propose jamais.
	 *
	 * `number` est l'identité de la fiche conservée (contrat de la planche). `wallet` ne s'arbitre
	 * pas non plus : une fiche qui en porte une ne peut pas être absorbée, et celle de la fiche
	 * conservée ne bouge pas. `user` est mécanique : une paire à deux comptes n'est pas fusionnable,
	 * il n'y a donc jamais deux valeurs à départager. `thirdParty` est un identifiant d'une base
	 * `structure_<id>` que `build()` ne peut pas valider depuis la base unique.
	 *
	 * `name` n'est exclu que pour un particulier et un professionnel, où il serait un choix sans
	 * effet : `CustomerLib::update()` rappelle `fillName()` dès qu'une des trois propriétés du nom
	 * est écrite, et le callback `name.empty` le remet à NULL. Sur un **point de vente**, au
	 * contraire, `name` est le seul porteur de l'identité, les trois autres étant forcés à NULL par
	 * leurs propres callbacks : l'exclure y rendrait deux points de vente de noms différents
	 * indiscernables.
	 *
	 * ⚠️ Des cinq, seul `name` figure aujourd'hui dans une liste de `CustomerLib::getPropertiesUpdate()`
	 * et retire donc réellement quelque chose. Les quatre autres sont un filet pour le jour où ces
	 * listes s'élargiront ; c'est `name` que le test éprouve, les autres ne sauraient pas échouer.
	 */
	public const PROPERTIES_EXCLUDED = ['number', 'wallet', 'user', 'thirdParty'];

	/**
	 * Ce que la catégorie gouverne, et qui ne s'arbitre donc pas entre deux fiches de catégories
	 * différentes.
	 *
	 * Les trois catégories n'ont pas le même porteur d'identité — `commercialName` pour un
	 * professionnel, `firstName`/`lastName` pour un particulier, `name` pour un point de vente — et
	 * les callbacks de `Customer` neutralisent ceux des autres (`module/Customer.e.php:536`, `553`,
	 * `585`, `606`). `groups.check` (`:786`) ne garde de même que les groupes du type retenu.
	 * Proposés séparément, ces champs produisent des fiches sans nom ou sans groupe, en silence.
	 *
	 * La fusion réunit un historique, elle ne transforme pas un particulier en professionnel : ce
	 * changement a ses propres conséquences (TVA, facturation, cagnotte interdite au professionnel)
	 * et se fait par « Modifier le client », qui les tient. Deux fiches de catégories différentes se
	 * fusionnent donc en gardant l'identité de la fiche conservée.
	 */
	public const PROPERTIES_CATEGORY = ['category', 'groups', 'firstName', 'lastName', 'commercialName', 'name', 'legalName'];

	/**
	 * Une adresse se choisit d'un bloc, jamais ligne à ligne.
	 *
	 * `\user\User::propertyAddress()` (`base/user/module/User.e.php:415`) lève « Invalid address
	 * build » dès qu'on lui passe entre une et trois des quatre propriétés d'une adresse. Composer
	 * une liste à la carte est donc impossible, et ce serait de toute façon douteux : une rue d'une
	 * fiche avec la ville de l'autre ne désigne aucun lieu.
	 */
	public const ADDRESSES = [
		'invoiceAddress' => ['invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity'],
		'deliveryAddress' => ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity']
	];

	/**
	 * Les fiches de la même structure qui ressemblent à celle-ci.
	 *
	 * Courriel, nom, téléphone. Le nom se lit sur `name` et non sur la paire `firstName`/`lastName` :
	 * `CustomerLib::fillName()` construit `name` pour toutes les catégories, un prénom suivi du nom
	 * en capitales pour un particulier et le nom commercial pour un professionnel, alors que 8 462
	 * fiches professionnelles sur 9 130 n'ont pas de `firstName`. La paire ne voyait donc aucun
	 * doublon professionnel. `name` en trouve 727 groupes contre 525, mesuré le 2026-09-06 sur les
	 * fiches actives, et sa collation `utf8mb4_general_ci` rapproche « Le Boulanger » de
	 * « le boulanger ».
	 */
	public static function getCandidates(Customer $e, int $limit = 20): \Collection {

		$e->expects(['id', 'structure', 'email', 'name', 'phone']);

		$conditions = [];

		if($e['email'] !== NULL) {
			$conditions[] = 'm1.email = '.Customer::model()->format($e['email']);
		}

		if($e['phone'] !== NULL) {
			$conditions[] = 'm1.phone = '.Customer::model()->format($e['phone']);
		}

		if($e['name'] !== NULL) {
			$conditions[] = 'm1.name = '.Customer::model()->format($e['name']);
		}

		if($conditions === []) {
			return new \Collection();
		}

		return Customer::model()
			->select(self::getSelection())
			->whereStructure($e['structure'])
			->whereId('!=', $e)
			->whereStatus(Customer::ACTIVE)
			->whereMergedTo(NULL)
			->where(new \Sql('('.join(' OR ', $conditions).')'))
			->sort(['createdAt' => SORT_DESC])
			->getCollection(0, $limit);

	}

	/**
	 * La fiche désignée à la main, rendue sous la forme d'une collection de candidates.
	 *
	 * Une fiche cherchée et une fiche proposée empruntent ainsi la même ligne de tableau, donc le
	 * même endroit pour dire ce qui la refuse. Une fiche déjà fusionnée ou porteuse d'une cagnotte
	 * est rendue quand même : c'est l'écran qui en dit la raison, la faire disparaître laisserait
	 * l'utilisateur chercher une fiche qu'il vient de nommer.
	 */
	public static function getFromChoice(Customer $e, int $id): \Collection {

		$e->expects(['id', 'structure']);

		$eCustomer = CustomerLib::getById($id, self::getSelection());

		if(
			$eCustomer->empty() or
			$eCustomer->is($e) or
			$eCustomer['structure']->is($e['structure']) === FALSE
		) {
			return new \Collection();
		}

		return new \Collection([$eCustomer['id'] => $eCustomer]);

	}

	public static function getSelection(): array {

		return Customer::getSelection() + [
			'nSale' => Sale::model()
				->wherePreparationStatus('NOT IN', [Sale::DRAFT, Sale::CANCELED])
				->group('customer')
				->delegateProperty('customer', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0)
		];

	}

	/**
	 * Les champs qui diffèrent entre les deux fiches, dans l'ordre des propriétés du Lib.
	 *
	 * L'écran n'affiche que ceux-là : les champs identiques ou vides des deux côtés ne demandent
	 * aucune décision, et une fiche en porte une quarantaine.
	 */
	public static function getDifferences(Customer $eCustomerKept, Customer $eCustomerMerged): array {

		$properties = self::getProperties($eCustomerKept, $eCustomerMerged);

		$differences = [];

		foreach($properties as $property) {

			$kept = self::getComparable($eCustomerKept, $property);
			$merged = self::getComparable($eCustomerMerged, $property);

			if($kept === $merged) {
				continue;
			}

			if($kept === NULL and $merged === NULL) {
				continue;
			}

			$differences[] = $property;

		}

		return $differences;

	}

	/**
	 * Ce que la composition peut arbitrer : ce que le Lib accepte d'écrire, moins ce qui ne se
	 * choisit pas, les quatre lignes de chaque adresse réunies sous une seule entrée.
	 */
	public static function getProperties(Customer $e, Customer $eCustomerMerged = new Customer()): array {

		$propertiesExcluded = self::PROPERTIES_EXCLUDED;

		if($e->getCategory() !== Customer::COLLECTIVE) {
			$propertiesExcluded[] = 'name';
		}

		if($eCustomerMerged->notEmpty() and $e->getCategory() !== $eCustomerMerged->getCategory()) {
			$propertiesExcluded = array_merge($propertiesExcluded, self::PROPERTIES_CATEGORY);
		}

		$properties = [];

		foreach(array_diff(CustomerLib::getPropertiesUpdate()($e), $propertiesExcluded) as $property) {

			$address = self::getAddressOf($property);

			if($address === NULL) {
				$properties[] = $property;
			} else if(in_array($address, $properties) === FALSE) {
				$properties[] = $address;
			}

		}

		return $properties;

	}

	/** L'adresse à laquelle une propriété appartient, NULL si elle n'en fait pas partie. */
	public static function getAddressOf(string $property): ?string {

		foreach(self::ADDRESSES as $address => $properties) {
			if(in_array($property, $properties)) {
				return $address;
			}
		}

		return NULL;

	}

	/**
	 * Une valeur comparable entre deux fiches.
	 *
	 * Une propriété déléguée est un élément : c'est son identifiant qui distingue deux fiches, pas
	 * l'objet. Une valeur vide et une valeur absente disent la même chose ici, « ce champ n'est pas
	 * renseigné », et ne doivent donc pas produire une ligne à arbitrer.
	 */
	protected static function getComparable(Customer $e, string $property): mixed {

		if(isset(self::ADDRESSES[$property])) {

			$values = array_map(
				fn($line) => $e->offsetExists($line) ? $e[$line] : NULL,
				self::ADDRESSES[$property]
			);

			return (array_filter($values, fn($value) => $value !== NULL and $value !== '') === []) ? NULL : join('|', $values);

		}

		if($e->offsetExists($property) === FALSE) {
			return NULL;
		}

		$value = $e[$property];

		if($value instanceof \Element) {
			return $value->empty() ? NULL : $value['id'];
		}

		if($value === '' or $value === []) {
			return NULL;
		}

		return $value;

	}

	/**
	 * La valeur cochée d'avance pour chaque champ arbitré.
	 *
	 * Ne rien perdre sans l'avoir demandé : quand un seul des deux côtés porte une valeur, c'est lui
	 * qui est proposé. La fiche conservée ne l'emporte que si les deux en portent une, auquel cas le
	 * choix est réel et revient à son propriétaire. C'est une proposition, pas une décision :
	 * `buildFromChoices()` n'obéit qu'à ce qui lui est posté.
	 */
	public static function getDefaultChoices(Customer $eCustomerKept, Customer $eCustomerMerged, array $differences): array {

		$choices = [];

		foreach($differences as $property) {

			$choices[$property] = (
				self::hasValue($eCustomerKept, $property) === FALSE and
				self::hasValue($eCustomerMerged, $property)
			) ? $eCustomerMerged['id'] : $eCustomerKept['id'];

		}

		return $choices;

	}

	/**
	 * Cette fiche porte-t-elle quelque chose pour ce champ ?
	 *
	 * Un booléen faux et un zéro sont des valeurs, pas des absences : seuls NULL, la chaîne vide, le
	 * tableau vide et un élément vide comptent pour rien. Une adresse porte quelque chose dès qu'une
	 * de ses quatre lignes en porte.
	 */
	protected static function hasValue(Customer $e, string $property): bool {

		if(isset(self::ADDRESSES[$property])) {

			foreach(self::ADDRESSES[$property] as $line) {
				if(self::hasValue($e, $line)) {
					return TRUE;
				}
			}

			return FALSE;

		}

		if($e->offsetExists($property) === FALSE) {
			return FALSE;
		}

		$value = $e[$property];

		if($value instanceof \Element) {
			return $value->notEmpty();
		}

		return ($value !== NULL and $value !== '' and $value !== []);

	}

	/**
	 * Applique sur la fiche conservée les champs que l'utilisateur a pris à la fiche absorbée.
	 *
	 * Tout passe par `build()`, y compris pour une valeur qui vient d'un élément déjà en base : c'est
	 * le point de passage unique de la validation, et le contourner ferait diverger cet écran de
	 * l'API sur les mêmes données. Rien n'est écrit si l'utilisateur n'a rien pris.
	 */
	public static function buildFromChoices(Customer $eCustomerKept, Customer $eCustomerMerged, array $choices): array {

		$input = [];
		$properties = [];

		foreach(self::getDifferences($eCustomerKept, $eCustomerMerged) as $property) {

			if((int)($choices[$property] ?? 0) !== $eCustomerMerged['id']) {
				continue;
			}

			// Une adresse choisie amène ses quatre lignes, y compris celles qui ne différaient pas :
			// `propertyAddress()` les exige toutes les quatre ou aucune.
			foreach(self::ADDRESSES[$property] ?? [$property] as $line) {
				$input[$line] = self::getInputValue($eCustomerMerged, $line);
				$properties[] = $line;
			}

		}

		if($properties === []) {
			return [];
		}

		// `new \PropertyList('update')` et non le défaut : deux callbacks de `Customer::build()` lisent
		// `$l->for` (`email.save` et `category.user`), et un `for` à NULL les fait lever une exception
		// non rattrapée. `ModulePage` le passe toujours (`framework/core/Module.php:5463`).
		// L'origine `merge` dit à `email.duplicate` et `email.retired` que la fiche absorbée, qui porte encore l'adresse
		// reprise tant que la fusion n'est pas écrite, n'est pas un doublon.
		$eCustomerKept['eCustomerMerged'] = $eCustomerMerged;
		$eCustomerKept->build($properties, $input, new \PropertyList('update', 'merge'));

		return $properties;

	}

	/** `build()` lit ce qu'un formulaire poste : l'identifiant d'un élément, pas l'élément. */
	protected static function getInputValue(Customer $e, string $property): mixed {

		$value = $e[$property];

		if($value instanceof \Element) {
			return $value->empty() ? NULL : $value['id'];
		}

		return $value;

	}

	/**
	 * Réunit les deux fiches.
	 *
	 * ⚠️ Tout ce qui peut faire échouer la fusion se contrôle **avant** la transaction.
	 * `Module::rollBack()` ne dépile pas : il remet la pile à zéro et défait tout, quel que soit
	 * l'étage (`framework/core/Module.php:1900`). Un `rollBack()` venu d'un Lib appelé annulerait
	 * donc la fusion entière, et la suite de cette méthode continuerait d'écrire hors transaction,
	 * sans erreur visible. La parade n'est pas de le rattraper, c'est de n'appeler ici que des
	 * chemins qui ne peuvent plus échouer.
	 */
	public static function merge(Customer $eCustomerKept, Customer $eCustomerMerged, array $choices = []): void {

		$eCustomerKept->expects(['id', 'structure', 'user', 'mergedTo', 'thirdParty']);
		$eCustomerMerged->expects(['id', 'structure', 'user', 'usedWallet', 'mergedTo']);

		if($eCustomerKept->is($eCustomerMerged)) {
			Customer::fail('merge.self');
			return;
		}

		if($eCustomerKept['structure']->is($eCustomerMerged['structure']) === FALSE) {
			Customer::fail('merge.structure');
			return;
		}

		// Les deux sens se contrôlent : une fiche déjà absorbée n'a plus d'historique à donner, et
		// en recevoir sur elle le rendrait invisible, son écran renvoyant vers une troisième fiche
		// qui ne le porte pas.
		if($eCustomerKept['mergedTo']->notEmpty()) {
			Customer::fail('merge.keptMerged');
			return;
		}

		if($eCustomerMerged['mergedTo']->notEmpty()) {
			Customer::fail('merge.merged');
			return;
		}

		// `usedWallet` et non `wallet` : désactiver une cagnotte remet le solde à NULL sans effacer
		// ses mouvements, qui nomment cette fiche. Le solde du moment ne dit donc pas s'il y en a eu.
		if($eCustomerMerged['usedWallet']) {
			Customer::fail('merge.wallet');
			return;
		}

		if($eCustomerKept->acceptMergeUser($eCustomerMerged) === FALSE) {
			Customer::fail('merge.users');
			return;
		}

		$eCustomerMerged['passActive'] = \pass\PassLib::hasActiveByCustomer($eCustomerMerged);

		if($eCustomerKept->acceptMergePass($eCustomerMerged) === FALSE) {
			Customer::fail('merge.pass');
			return;
		}

		// L'arbitrage se construit avant la transaction et n'écrit rien : `build()` peut refuser une
		// valeur, et la fusion étant sans retour, un refus ne doit rien laisser derrière lui.
		$fw = new \FailWatch();

		$properties = self::buildFromChoices($eCustomerKept, $eCustomerMerged, $choices);

		if($fw->ko()) {
			return;
		}

		// ⚠️ Ouvrir la base par structure AVANT la transaction. `StructureLib::connectDatabase()` migre,
		// donc exécute du DDL : en MySQL un `ALTER TABLE` valide implicitement la transaction en
		// cours, qui serait close sans que rien ne le signale. Fait ici, les appels qui suivent
		// ressortent aussitôt (`Structure::isConnected()`).
		//
		// Deux chemins y mènent depuis cette méthode, et leurs conditions ne se recouvrent pas :
		// `SaleLib::updateCustomer()` (`Sale.l.php:1902`) sous `hasAccounting`, et
		// `CustomerLib::update()` (`Customer.l.php:743`) quand l'adresse électronique est arbitrée
		// sur une fiche rattachée à un tiers, ce qui dépend de `Structure::acceptInvoicing()`.
		// Une structure sans comptabilité mais facturant en France emprunte le second sans le premier.
		// Un troisième y mène, l'import de ventes : les documents à importer et le client retenu pour l'AMAP d'une
		// feuille AmapJ. `isEnabled()` et non `acceptStructure()` : les documents d'une structure qui perd
		// l'offre restent dans sa base, et reviennent avec l'offre.
		$external = \external\ExternalSetting::isEnabled($eCustomerKept['structure']);

		if(
			$eCustomerKept['structure']->hasAccounting() or
			(in_array('electronicAddress', $properties) and $eCustomerKept['thirdParty']->notEmpty()) or
			$external
		) {
			\structure\StructureLib::connectDatabase($eCustomerKept['structure']);
		}

		// Le conflit possible du déplacement des grilles est réglé par GridLib::updateCustomer(),
		// qui supprime avant de déplacer : aucun UNIQUE(customer, product) ne peut plus se heurter.
		Customer::model()->beginTransaction();

			if($properties !== []) {
				CustomerLib::update($eCustomerKept, $properties);
			}

			self::moveSales($eCustomerKept, $eCustomerMerged);

			InvoiceLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			GridLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\payment\LinkLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\mail\EmailLib::updateCustomer($eCustomerMerged, $eCustomerKept);

			if($external) {
				\external\DocumentLib::updateCustomer($eCustomerMerged, $eCustomerKept);
				\external\SheetMappingLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			}

			self::notify('customerMerged', $eCustomerMerged, $eCustomerKept);
			CustomerInviteLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			MarketDeviceDraftLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\MembershipLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\MembershipRequestLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\ContractWaitingLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\SubscriptionInvitationLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\VolunteerLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\RemindStopLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\DutyExemptionLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\CustomerLinkLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\amap\SubscriptionLib::updateCustomer($eCustomerMerged, $eCustomerKept);
			\pass\PassLib::updateCustomer($eCustomerMerged, $eCustomerKept);

			self::moveUser($eCustomerKept, $eCustomerMerged);
			self::moveRestrictions($eCustomerKept, $eCustomerMerged);

			$eCustomerMerged['status'] = Customer::INACTIVE;
			$eCustomerMerged['mergedTo'] = $eCustomerKept;
			$eCustomerMerged['mergedAt'] = new \Sql('NOW()');

			CustomerLib::update($eCustomerMerged, ['status', 'mergedTo', 'mergedAt']);

		Customer::model()->commit();

	}

	/**
	 * Les ventes une par une, par le Lib qui sait ce qu'une vente entraîne.
	 *
	 * `SaleLib::updateCustomer()` cascade `Item.customer`, purge les PDF en cache et prévient la
	 * comptabilité. Il n'appelle pas `Sale::acceptUpdateCustomer()`, qui vit sur la route : la
	 * fusion outrepasse donc ce garde, comme l'utilisateur l'a décidé le 2026-09-06. Le garde
	 * protège un transfert isolé, où la vente changerait de client sans sa facture ; ici les deux
	 * partent ensemble vers la même fiche, donc rien ne se désaccorde.
	 */
	protected static function moveSales(Customer $eCustomerKept, Customer $eCustomerMerged): void {

		$cSale = Sale::model()
			->select(Sale::getSelection())
			->whereCustomer($eCustomerMerged)
			->whereStructure($eCustomerMerged['structure'])
			->getCollection();

		foreach($cSale as $eSale) {
			SaleLib::updateCustomer($eSale, $eCustomerKept);
		}

		// Seule écriture de la fusion qui franchit la frontière du tenant, et c'est voulu : le
		// client d'une boutique partagée est posé sur les ventes des producteurs membres, qui
		// appartiennent à d'autres structures (`Sale.e.php`, callback de `shopDate`). L'identifiant
		// du client absorbé borne à lui seul, une structure ne pouvant pas porter celui d'une autre.
		SaleLib::updateSharedCustomer($eCustomerMerged, $eCustomerKept);

	}

	/** Détacher avant de rattacher : `UNIQUE(structure, user)` refuse les deux fiches à la fois. */
	protected static function moveUser(Customer $eCustomerKept, Customer $eCustomerMerged): void {

		if(
			$eCustomerMerged['user']->empty() or
			$eCustomerKept['user']->notEmpty()
		) {
			return;
		}

		$eUser = $eCustomerMerged['user'];

		CustomerLib::dissociateUser($eCustomerMerged);

		$eCustomerKept['user'] = $eUser;

		CustomerLib::update($eCustomerKept, ['user']);

	}

	/**
	 * Les cinq colonnes json qui portent des identifiants de client sans qu'aucune clé étrangère
	 * ne le sache : deux sur l'offre, deux sur le mode de règlement, une sur la boutique. Une
	 * fusion qui en oublie une laisse une autorisation qui ne désigne plus personne.
	 */
	protected static function moveRestrictions(Customer $eCustomerKept, Customer $eCustomerMerged): void {

		\catalog\OfferLib::updateCustomer($eCustomerMerged, $eCustomerKept);
		\payment\MethodLib::updateCustomer($eCustomerMerged, $eCustomerKept);
		\shop\ShopLib::updateCustomer($eCustomerMerged, $eCustomerKept);

	}

}
?>
