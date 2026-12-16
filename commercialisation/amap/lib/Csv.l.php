<?php
namespace amap;

/**
 * L'export des adhérents d'une AMAP : l'identité et le contact que porte la fiche, l'adhésion quand le
 * collectif en demande une, et les réponses au formulaire d'adhésion qu'il a ouvertes.
 *
 * Il ne passe pas par l'export des clients de `selling`, que tout le parc utilise et dont la moitié des
 * colonnes sont vides pour un adhérent par construction (raison sociale, SIRET, adresses de
 * facturation et de livraison, remise). Une route propre au package laisse cet export intact pour les
 * structures productrices.
 */
class CsvLib {

	/**
	 * Les réponses au formulaire qui ont une colonne : celles que le collectif demande, dans l'ordre du
	 * formulaire, et aucune quand le formulaire est éteint. Le Lib et l'en-tête lisent la même liste,
	 * sans quoi une ligne et son en-tête n'auraient pas le même nombre de colonnes.
	 *
	 * @return array<string>
	 */
	public static function getExportCustomersFields(Configuration $eConfiguration): array {

		$eConfiguration->expects(['features', 'formFields']);

		if($eConfiguration->hasFeature('form') === FALSE) {
			return [];
		}

		return array_values(array_intersect(MembershipRequest::FIELDS, $eConfiguration['formFields']));

	}

	/**
	 * Les colonnes de l'export, dans l'ordre du fichier : l'en-tête, chaque ligne et la documentation
	 * les lisent ici. Les quatre premières sont celles de l'import des adhérents, sous le code que
	 * `selling\CsvLib::IMPORT_CUSTOMER_COLUMNS` attend, pour qu'un fichier exporté se réimporte.
	 *
	 * @return array<string>
	 */
	public static function getExportCustomersColumns(bool $membership, array $fields): array {

		$columns = ['private_first_name', 'private_last_name', 'email', 'phone', 'account', 'opt_in'];

		if($membership) {
			array_push($columns, 'membership_status', 'membership_end', 'membership_amount');
		}

		foreach($fields as $field) {

			$columns[] = match($field) {
				MembershipRequest::FIELD_ADDRESS => 'address',
				MembershipRequest::FIELD_HOUSEHOLD => 'household',
				MembershipRequest::FIELD_CHARTER => 'charter'
			};

		}

		return $columns;

	}

	/**
	 * Les colonnes de l'export en trois parties, comme la documentation les présente : celles de chaque
	 * export, celles que la cotisation ajoute, puis une par champ facultatif du formulaire d'adhésion.
	 *
	 * @return array{customers: array<string>, membership: array<string>, form: array<string>}
	 */
	public static function getExportCustomersParts(): array {

		$columns = self::getExportCustomersColumns(FALSE, []);

		return [
			'customers' => $columns,
			'membership' => array_values(array_diff(self::getExportCustomersColumns(TRUE, []), $columns)),
			'form' => array_values(array_diff(self::getExportCustomersColumns(FALSE, MembershipRequest::FIELDS), $columns)),
		];

	}

	/**
	 * Les adhérents actifs, comme l'onglet par défaut de la liste. Chacun porte son contact, qui dit
	 * s'il accepte les envois, et selon les colonnes demandées sa dernière adhésion et sa dernière
	 * demande acceptée.
	 */
	public static function getExportCustomers(\structure\Structure $eStructure, bool $membership, array $fields): \Collection {

		$cCustomer = \selling\Customer::model()
			->select([
				'id', 'firstName', 'lastName', 'email', 'phone', 'user',
				'contact' => \mail\Contact::model()
					->select(['email', 'optIn'])
					->whereStructure($eStructure)
					->delegateElement('email', propertyParent: 'email')
			])
			->whereStructure($eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->sort(['lastName' => SORT_ASC, 'firstName' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		if($membership) {
			MembershipLib::fillForCustomers($eStructure, $cCustomer);
		}

		if($fields !== []) {
			MembershipRequestLib::fillForCustomers($eStructure, $cCustomer);
		}

		return $cCustomer;

	}

	/**
	 * Le bilan par adhérent : chacun avec sa dernière adhésion, celle que la colonne de l'écran
	 * Adhérents montre, et le nombre et le montant de ses contrats sur la période de cette adhésion.
	 *
	 * La période est celle de chaque adhérent et non une période commune : une cotisation à date
	 * anniversaire, le réglage par défaut, en donne une par adhérent. Sans adhésion, ou quand le
	 * collectif n'en demande pas, c'est le jour même, donc les contrats en cours.
	 *
	 * Un contrat compte quand l'adhérent en est le titulaire, que la souscription engage (brouillons
	 * écartés, résiliations comprises pour ce qu'elles ont dû) et que sa période croise celle de
	 * l'adhésion. Son montant est celui de la saison, `fillAmountsBySubscriptions()`, que la fiche et
	 * la grille affichent : aucun second calcul. Les rattachements archivés comptent, un bilan portant
	 * aussi sur ce qui a été livré avant l'archivage.
	 *
	 * ⚠️ Trois requêtes et non une jointure, comme `SubscriptionLib::getByAmapAndCustomer()` :
	 * `amapSubscription` ne porte pas le collectif, c'est le contrat qui le borne.
	 */
	public static function getExportBalance(\structure\Structure $eStructure, bool $membership): \Collection {

		$cCustomer = \selling\Customer::model()
			->select(['id', 'firstName', 'lastName', 'email'])
			->whereStructure($eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->sort(['lastName' => SORT_ASC, 'firstName' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		if($membership) {
			MembershipLib::fillForCustomers($eStructure, $cCustomer, ['sale' => ['paymentStatus']]);
		}

		$today = \Clock::date();

		foreach($cCustomer as $eCustomer) {

			$eMembership = $membership ? $eCustomer['eMembership'] : new Membership();

			$eCustomer['periodStart'] = $eMembership->empty() ? $today : $eMembership['startAt'];
			$eCustomer['periodEnd'] = $eMembership->empty() ? $today : $eMembership['endAt'];
			$eCustomer['contracts'] = [];
			$eCustomer['contractsAmount'] = 0.0;

		}

		$cSubscription = self::getBalanceSubscriptions($eStructure, $cCustomer);

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		foreach($cSubscription as $eSubscription) {

			$eCustomer = $cCustomer[$eSubscription['customer']['id']];

			$eCustomer['contracts'][$eSubscription['contract']['id']] = $eSubscription['contract']['id'];
			// Chaque souscription au centime de ses échéances, comme l'engagé du bilan d'une période
			// (`BalanceLib::getByPeriod()`), puis la somme exacte.
			$eCustomer['contractsAmount'] = SubscriptionLib::getAmountSum($eCustomer['contractsAmount'], SubscriptionPaymentLib::getAmountPlanned($eSubscription['amount']));

		}

		foreach($cCustomer as $eCustomer) {
			$eCustomer['contracts'] = count($eCustomer['contracts']);
		}

		return $cCustomer;

	}

	/** Les souscriptions que le bilan compte, chacune avec le profil et le régime d'absence que son montant lit. */
	private static function getBalanceSubscriptions(\structure\Structure $eStructure, \Collection $cCustomer): \Collection {

		$cProducer = Producer::model()
			->select(['id'])
			->whereAmap($eStructure)
			->getCollection();

		if($cProducer->empty() or $cCustomer->empty()) {
			return new \Collection();
		}

		$cContract = Contract::model()
			->select(['id', 'profile', 'absence', 'paymentMode', 'invoicing'])
			->whereProducer('IN', $cProducer)
			->getCollection(NULL, NULL, 'id');

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select(['id', 'customer', 'contract', 'unitPrice', 'number', 'paymentMode', 'invoicing', 'startAt', 'endAt'])
			->whereContract('IN', $cContract)
			->whereCustomer('IN', $cCustomer)
			->whereStatus('!=', Subscription::DRAFT)
			// Une souscription résiliée avant sa première distribution n'en garde aucune, et sa période
			// réduite à ce jour-là la ferait compter au bilan pour rien. Se décide sur ses lignes, comme
			// tout ce qui compte ce qu'elle a pris.
			->or(
				fn() => $this->whereStatus('!=', Subscription::CANCELED),
				fn() => $this->where(new SubscriptionDistributionModel()->whereSubscription(new \Sql('m1.id'))->existsSql())
			)
			->getCollection(NULL, NULL, 'id');

		foreach($cSubscription as $eSubscription) {
			$eSubscription['contract'] = $cContract[$eSubscription['contract']['id']];
		}

		return $cSubscription->find(function(Subscription $eSubscription) use($cCustomer) {

			$eCustomer = $cCustomer[$eSubscription['customer']['id']];

			return (
				$eSubscription['startAt'] <= $eCustomer['periodEnd'] and
				$eSubscription['endAt'] >= $eCustomer['periodStart']
			);

		});

	}

	/**
	 * Les mois que l'entrée « Livraisons du mois » propose, dans l'ordre du calendrier : ceux où l'AMAP
	 * a au moins une distribution active, du mois en cours et des onze précédents, puis tous ceux des
	 * dates posées à venir. Douze mois suffisent à retrouver les derniers mois d'un contrat après sa
	 * dernière distribution, et la liste reste courte au fil des années.
	 *
	 * Une distribution annulée ne sert rien, et `getExportDeliveries()` l'écarte : un mois qui n'a
	 * qu'elle rendrait l'en-tête seul.
	 *
	 * @return array<string> des mois `YYYY-MM`
	 */
	public static function getDeliveriesMonths(\structure\Structure $eStructure): array {

		$from = new \DateTimeImmutable(substr(\Clock::date(), 0, 7).'-01')->modify('-11 months')->format('Y-m-d');

		$cDistribution = Distribution::model()
			->select([
				'id', 'status',
				'shopDate' => ['deliveryDate']
			])
			->join(\shop\Date::model(), 'm1.shopDate = m2.id')
			->where('m1.amap', $eStructure)
			->where('m1.status', Distribution::ACTIVE)
			->where('m2.deliveryDate', '>=', $from)
			->sort(new \Sql('m2.deliveryDate ASC, m1.id ASC'))
			->getCollection(NULL, NULL, 'id');

		return self::getMonths($cDistribution);

	}

	/**
	 * Les mois où tombe au moins une de ces distributions active, dans leur ordre : ceux que l'export des
	 * livraisons propose.
	 *
	 * @return array<string> des mois `YYYY-MM`
	 */
	public static function getMonths(\Collection $cDistribution): array {

		$months = [];

		foreach($cDistribution as $eDistribution) {

			if($eDistribution['status'] === Distribution::ACTIVE) {
				$months[] = substr($eDistribution['shopDate']['deliveryDate'], 0, 7);
			}

		}

		return array_values(array_unique($months));

	}

	/**
	 * Les livraisons d'un mois : les distributions actives de l'AMAP qui y tombent, chacune avec ce
	 * qu'elle sert sur `cSubscription`, une entrée par adhérent, contrat et produit, rangées par
	 * adhérent, producteur et produit, et la quantité servie sur `numberDistribution`.
	 *
	 * Ce qu'une date sert est ce que le producteur y prépare et ce que ses ventes facturent : les
	 * engagements des deux passes (`getEngagedByProducersAndDistributions()`, absences écartées,
	 * reports reçus, brouillons exclus), regroupés par `SaleLib::aggregateCustomers()`, qui additionne
	 * le panier retenu et le panier reçu d'une même souscription en une ligne (R-29). Les rattachements
	 * archivés comptent, pour la raison écrite sur `getExportBalance()`.
	 *
	 * Un adhérent peut souscrire plusieurs fois au même contrat (R-18) : ses souscriptions s'additionnent
	 * ici par contrat et par produit, deux lignes identiques ne se distinguant pas dans un tableur. Une
	 * commande par date sans case lue n'a pas de produit (K2a), et garde sa ligne au produit vide.
	 *
	 * Un mois sans distribution rend une collection vide, donc un fichier réduit à son en-tête.
	 */
	public static function getExportDeliveries(\structure\Structure $eStructure, string $month): \Collection {

		$cDistribution = DistributionLib::getByPeriod($eStructure, $month.'-01', date('Y-m-t', strtotime($month.'-01')))
			->find(fn(Distribution $eDistribution) => $eDistribution['status'] === Distribution::ACTIVE);

		$cProducer = Producer::model()
			->select(['id'])
			->whereAmap($eStructure)
			->getCollection(NULL, NULL, 'id');

		if($cDistribution->empty() or $cProducer->empty()) {
			return new \Collection();
		}

		$ccSubscriptionDistribution = SubscriptionDistributionLib::getEngagedByProducersAndDistributions($cProducer, $cDistribution, [
			'customer' => ['firstName', 'lastName'],
			'customerProducer',
			'contract' => ['name', 'paymentMode', 'invoicing', 'producer' => ['producer' => ['name']]],
			'product' => ['name'],
			'unitPrice', 'number', 'paymentMode', 'invoicing'
		]);

		$collator = \L::getCollator(TRUE);

		foreach($cDistribution as $distributionId => $eDistribution) {

			$cSubscriptionDistribution = $ccSubscriptionDistribution->offsetExists($distributionId) ? $ccSubscriptionDistribution[$distributionId] : new \Collection();

			$cSubscription = new \Collection();

			foreach(SaleLib::aggregateCustomers($cSubscriptionDistribution) as $eCustomer) {

				foreach($eCustomer['cSubscription'] as $eSubscription) {

					$key = $eSubscription['customer']['id'].'_'.$eSubscription['contract']['id'].'_'.($eSubscription['product']->empty() ? 0 : $eSubscription['product']['id']);

					if($cSubscription->offsetExists($key)) {
						$cSubscription[$key]['numberDistribution'] += $eSubscription['numberDistribution'];
					} else {
						$cSubscription[$key] = clone $eSubscription;
					}

				}

			}

			$cSubscription->sort(fn(Subscription $e1, Subscription $e2) => (
				$collator->compare($e1['customer']['lastName'] ?? '', $e2['customer']['lastName'] ?? '') ?:
				$collator->compare($e1['customer']['firstName'] ?? '', $e2['customer']['firstName'] ?? '') ?:
				$collator->compare($e1['contract']['producer']['producer']['name'], $e2['contract']['producer']['producer']['name']) ?:
				$collator->compare($e1['product']->empty() ? '' : $e1['product']['name'], $e2['product']->empty() ? '' : $e2['product']['name']) ?:
				($e1['id'] <=> $e2['id'])
			));

			$eDistribution['cSubscription'] = $cSubscription;

		}

		return $cDistribution;

	}

}
?>
