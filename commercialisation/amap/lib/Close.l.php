<?php
namespace amap;

/**
 * La fermeture d'une AMAP et sa fin. Le bureau ne ferme l'AMAP que lorsque plus aucun de ses
 * producteurs n'y doit un panier ni n'y attend un règlement (`ProducerLib::getServingSql()`) : le
 * panneau dit ce qui retient (`fillProducersServing()`), d'après ce que la page lit
 * (`Structure::acceptCloseIdle()`), et la fermeture le relit sous verrou (`lockForClose()`). Fermée,
 * elle est finie dans le même geste : ses producteurs la quittent, son équipe perd l'accès, et plus
 * personne ne la voit.
 *
 * Une AMAP peut pourtant être fermée et encore retenue : fermée avant que la règle existe, ou
 * signée par un adhérent entre la lecture de la page et la fermeture. Elle sert alors ce qui court,
 * son équipe distribue, pointe et encaisse, chaque producteur y livre ce qu'il doit
 * (`StructureLib::update()`), et elle est finie le jour où plus rien ne la retient, par la passe de
 * nuit ou par le script qui redresse les AMAP fermées avant la fin
 * (`migration/2026-11-23-amap-fermees-finies.md`), tous deux par `finish()`.
 */
class CloseLib {

	/**
	 * Les AMAP fermées qui ne sont pas encore finies et que plus rien ne retient. Une AMAP finie ne
	 * garde ni membre ouvert, ni rattachement actif, ni connexion à Stripe : elle sort de la lecture,
	 * ce qui rend la passe de nuit et le script sans effet la seconde fois. Celle dont la déliaison de
	 * Stripe a échoué y reste, et la nuit suivante la reprend.
	 *
	 * Deux requêtes : le prédicat de ce qui retient s'écrit en `s` (`ProducerLib::getServingSql()`) et
	 * ne se cite pas depuis une requête sur les structures, dont il lirait les tables.
	 */
	public static function getFinishable(\structure\Structure $eStructureOnly = new \structure\Structure()): \Collection {

		$retained = [
			new \structure\MemberModel()
				->whereStructure(new \Sql('m1.id'))
				->whereStructureStatus(\structure\Member::ACTIVE)
				->existsSql(),
			new ProducerModel()
				->whereAmap(new \Sql('m1.id'))
				->whereStatus(Producer::ACTIVE)
				->existsSql(),
			\payment\ConnectedAccountLib::getLinkedSql(new \Sql('m1.id')),
		];

		$cStructure = \structure\Structure::model()
			->select(['id', 'name', 'type', 'status', 'version'])
			->whereType(\structure\Structure::AMAP)
			->whereStatus(\structure\Structure::CLOSED)
			->whereId($eStructureOnly, if: $eStructureOnly->notEmpty())
			->where(new \Sql('('.implode(' OR ', array_filter($retained, fn(?\Sql $sql) => $sql !== NULL)).')'))
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

		if($cStructure->empty()) {
			return $cStructure;
		}

		$amapsServing = Producer::model()
			->whereAmap('IN', $cStructure)
			->where(ProducerLib::getServingSql('m1.id'))
			->getColumn('amap')
			->getIds();

		return $cStructure->find(fn(\structure\Structure $eStructure) => in_array($eStructure['id'], $amapsServing) === FALSE);

	}

	/**
	 * Ce qui retient une AMAP (`fillServing()`), et avec `$detailed`, ce que lit le panneau de la fermeture
	 * (`StructureAmapUi::breakClose()`) : producteur par producteur, ce qui la retient
	 * (`fillProducersServing()`), ou, quand rien ne la retient, ce que la fermeture retire (`fillRemoves()`).
	 */
	public static function fillClose(\structure\Structure $eStructureAmap, bool $detailed): void {

		self::fillServing($eStructureAmap);

		if($detailed === FALSE) {
			return;
		}

		if($eStructureAmap->acceptCloseIdle()) {
			self::fillRemoves($eStructureAmap);
		} else {
			self::fillProducersServing($eStructureAmap);
		}

	}

	/**
	 * Ce que `finish()` retire à l'AMAP et que son bureau connaît, en `amapCloseRemoves` : la boutique
	 * que la fonctionnalité allume (`shop`), le domaine de son site (`domain`) et la connexion à Stripe
	 * (`stripe`). La boutique qui porte ses contrats est supprimée aussi, mais le bureau ne la connaît
	 * pas sous ce nom : la pesée n'en parle que si la fonctionnalité est allumée.
	 */
	public static function fillRemoves(\structure\Structure $eStructureAmap): void {

		$eWebsite = \website\WebsiteLib::getByStructure($eStructureAmap);

		$eStructureAmap['amapCloseRemoves'] = [
			'shop' => $eStructureAmap->conf(Configuration::class)->hasShop(),
			'domain' => ($eWebsite->notEmpty() and $eWebsite['eWebsiteDomain']['domain'] !== NULL),
			'stripe' => \payment\PartnerLib::isLinked($eStructureAmap, \payment\Link::STRIPE)
		];

	}

	/**
	 * Ce qui retient une AMAP, pour la ligne que lit l'équipe d'une AMAP fermée
	 * (`StructureAmapUi::getClosedLine()`) et pour le refus de sa fermeture (`Structure::acceptCloseIdle()`).
	 * Une AMAP fermée que rien ne retient sera finie la nuit suivante.
	 */
	public static function fillServing(\structure\Structure $eStructureAmap): void {

		$eStructureAmap['amapServing'] = ProducerLib::getServingByAmaps(new \Collection([$eStructureAmap['id'] => $eStructureAmap]))[$eStructureAmap['id']] ?? [
			'subscriptions' => 0,
			'until' => NULL,
			'unpaid' => FALSE
		];

	}

	/**
	 * Ce qui retient l'AMAP, producteur par producteur, pour le panneau qui refuse sa fermeture
	 * (`StructureAmapUi::breakClose()`) : les rattachements que `ProducerLib::getServingSql()` retient,
	 * en `cProducerServing`, chacun avec :
	 * - actif, ses contrats qui ont encore des paniers à livrer (`cContractServing`), chacun avec son
	 *   nombre de souscriptions (`subscriptions`) et le jour du dernier panier (`until`) ;
	 * - retiré, ses souscriptions qui ont encore des paniers à livrer (`cSubscriptionServing`), chacune
	 *   avec le jour de son dernier panier, que le bureau peut résilier : la page de ses contrats ne lui
	 *   est plus ouverte ;
	 * - si un règlement y attend (`unpaid`, `ProducerLib::hasUnpaid()`), ce que doit chaque adhérent
	 *   sur ses contrats (`unpaidByCustomer`, `BalanceLib::getUnpaidByContract()`).
	 *
	 * Le panneau ne s'ouvre qu'au bureau (`Structure::canManage()`), qui lit déjà chacun de ces contrats
	 * (`Contract::canRead()`) : `getUnpaidByContract()` ne regarde pas qui lit.
	 *
	 * Le jour où l'AMAP pourra être fermée, le lendemain de son dernier panier (`amapClosableFrom`), se
	 * lit sur ce que `fillServing()` a posé.
	 */
	public static function fillProducersServing(\structure\Structure $eStructureAmap): void {

		$eStructureAmap->expects(['amapServing']);

		$until = $eStructureAmap['amapServing']['until'];
		$eStructureAmap['amapClosableFrom'] = ($until === NULL) ? NULL : date('Y-m-d', strtotime($until.' + 1 day'));

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eStructureAmap)
			->where(ProducerLib::getServingSql('m1.id'))
			->getCollection(index: 'id')
			->sort(['producer' => ['name']], natural: TRUE);

		$eStructureAmap['cProducerServing'] = $cProducer;

		if($cProducer->empty()) {
			return;
		}

		$deliveringUntil = ProducerLib::getDeliveringUntilByAmap($eStructureAmap);

		$cContract = Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', $cProducer)
			->whereStatus('!=', Contract::DRAFT)
			->sort(['startAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		$subscriptionsRetired = array_keys(array_filter($deliveringUntil, fn(array $delivering) => $cProducer[$delivering['producer']]['status'] === Producer::ARCHIVED));

		$cSubscriptionRetired = ($subscriptionsRetired === []) ? new \Collection() : Subscription::model()
			->select(Subscription::getSelection())
			->whereId('IN', $subscriptionsRetired)
			->getCollection(index: 'id');

		$collator = \L::getCollator(TRUE);

		foreach($cProducer as $eProducer) {

			$eProducer['cContractServing'] = new \Collection();
			$eProducer['cSubscriptionServing'] = new \Collection();

			foreach($deliveringUntil as $subscription => ['producer' => $producer, 'contract' => $contract, 'until' => $until]) {

				if($producer !== $eProducer['id']) {
					continue;
				}

				if($eProducer['status'] === Producer::ACTIVE) {

					if($eProducer['cContractServing']->offsetExists($contract) === FALSE) {
						$eContract = clone $cContract[$contract];
						$eContract['subscriptions'] = 0;
						$eContract['until'] = $until;
						$eProducer['cContractServing'][$contract] = $eContract;
					}

					$eContract = $eProducer['cContractServing'][$contract];
					$eContract['subscriptions']++;
					$eContract['until'] = max($eContract['until'], $until);

				} else {

					$eSubscription = $cSubscriptionRetired[$subscription];
					$eSubscription['until'] = $until;
					$eProducer['cSubscriptionServing'][$subscription] = $eSubscription;

				}

			}

			$eProducer['cSubscriptionServing']->sort(fn(Subscription $e1, Subscription $e2) => (
				$collator->compare($e1['customer']->getName(), $e2['customer']->getName()) ?:
				($e1['id'] <=> $e2['id'])
			));

			$eProducer['unpaid'] = ProducerLib::hasUnpaid($eProducer);
			$eProducer['unpaidByCustomer'] = $eProducer['unpaid'] ? self::getUnpaidByCustomer($cContract->find(fn(Contract $eContract) => $eContract['producer']->is($eProducer))) : [];

		}

	}

	/**
	 * Ce que doit chaque adhérent sur ces contrats d'un même rattachement, rangé par nom, pour un
	 * groupe du panneau par adhérent : ses échéances échues non notées réglées
	 * (`cSubscriptionPayment`), ce que sa cagnotte n'a pas réglé des distributions déjà livrées
	 * (`wallet`), et ce que doit chacune de ses souscriptions sur ses ventes et ses factures (`owed`,
	 * une entrée par souscription, une vente pouvant en régler plusieurs).
	 *
	 * @return list<array{eCustomer: \selling\Customer, cSubscriptionPayment: \Collection, wallet: float, owed: list<array>}>
	 */
	private static function getUnpaidByCustomer(\Collection $cContract): array {

		$unpaid = [];

		foreach($cContract as $eContract) {

			['cCustomerUnpaid' => $cCustomerUnpaid, 'cSubscription' => $cSubscription] = BalanceLib::getUnpaidByContract($eContract);

			foreach($cSubscription as $eSubscription) {

				$customer = $eSubscription['customerProducer']['id'];

				$unpaid[$customer] ??= ['eCustomer' => $eSubscription['customerProducer'], 'cSubscriptionPayment' => new \Collection(), 'wallet' => 0.0, 'owed' => []];

				foreach($eSubscription['cSubscriptionPayment'] as $eSubscriptionPayment) {
					$unpaid[$customer]['cSubscriptionPayment'][$eSubscriptionPayment['id']] = $eSubscriptionPayment;
				}

				if($eSubscription['owed']['sale'] + $eSubscription['owed']['invoice'] + $eSubscription['owed']['uninvoiced'] > 0.0) {
					$unpaid[$customer]['owed'][] = $eSubscription['owed'];
				}

			}

			foreach($cCustomerUnpaid as $eCustomer) {

				$unpaid[$eCustomer['id']] ??= ['eCustomer' => $eCustomer, 'cSubscriptionPayment' => new \Collection(), 'wallet' => 0.0, 'owed' => []];
				$unpaid[$eCustomer['id']]['wallet'] = SubscriptionLib::getAmountSum($unpaid[$eCustomer['id']]['wallet'], $eCustomer['unpaid']);

			}

		}

		foreach($unpaid as ['cSubscriptionPayment' => $cSubscriptionPayment]) {
			$cSubscriptionPayment->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC]);
		}

		$collator = \L::getCollator(TRUE);

		usort($unpaid, fn(array $unpaid1, array $unpaid2) => $collator->compare($unpaid1['eCustomer']->getName(), $unpaid2['eCustomer']->getName()));

		return $unpaid;

	}

	/**
	 * Ce qui retient l'AMAP, relu en tête de la transaction de sa fermeture (`StructureLib::close()`), sur
	 * la même lecture que la page (`Structure::acceptCloseIdle()`) : entre les deux, un adhérent peut avoir
	 * signé, ou un règlement être devenu dû. Vrai quand rien ne la retient. Le refus valide une
	 * transaction où rien n'est encore écrit, et la fermeture lève ensuite.
	 *
	 * L'AMAP d'abord (`DistributionLib::lockAmap()`), puis ses rattachements, dans l'ordre de la fin
	 * (`finishInTransaction()`) : deux fermetures de la même AMAP, ou une fermeture et la fin de la
	 * précédente, s'attendent au lieu de se bloquer en croix.
	 *
	 * ⚠️ Elle reste la première lecture de la transaction de la fermeture : `exists()` lit l'instantané,
	 * que MySQL fige à la première lecture cohérente de la transaction et non au verrou. Appelée après une
	 * autre lecture, elle relirait un état périmé.
	 *
	 * Le verrou ne retient pas une souscription neuve, qui verrouille ses contrats et non l'AMAP
	 * (`SubscriptionLib::lockContracts()`) : signée entre la relecture et la validation, elle laisse
	 * l'AMAP fermée et retenue, que la fin attend (`finishInTransaction()`).
	 *
	 * Une autre structure est libre avant toute requête : une ferme de formation se ferme sous la
	 * transaction de son appelant (`\training\FarmLib`), où aucun verrou de l'AMAP n'a sa place.
	 */
	public static function lockForClose(\structure\Structure $eStructure): bool {

		if($eStructure->isAmap() === FALSE) {
			return TRUE;
		}

		DistributionLib::lockAmap($eStructure);

		Producer::model()
			->select(['id'])
			->whereAmap($eStructure)
			->option('for-update')
			->getCollection();

		$serving = Producer::model()
			->whereAmap($eStructure)
			->where(ProducerLib::getServingSql('m1.id'))
			->exists();

		return ($serving === FALSE);

	}

	/**
	 * Les producteurs d'une AMAP fermée qui n'y doivent plus rien la quittent, comme par leur propre
	 * départ (`ProducerLib::archive()`) : un producteur garde l'AMAP tant qu'il y livre, même quand un
	 * autre la retient encore. Appelée dans la transaction de la fermeture, puis par la passe de nuit
	 * (`archiveIdleAll()`) pour ceux qui finissent de livrer ensuite.
	 */
	public static function archiveIdle(\structure\Structure $eStructureAmap): void {

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eStructureAmap)
			->whereStatus(Producer::ACTIVE)
			->where(new \Sql('NOT '.ProducerLib::getServingSql('m1.id')))
			->option('for-update')
			->getCollection();

		foreach($cProducer as $eProducer) {
			ProducerLib::archive($eProducer);
		}

	}

	/**
	 * `archiveIdle()` sur chaque AMAP fermée qui garde un producteur actif. Une AMAP en échec est
	 * consignée et n'arrête pas les suivantes, comme `finish()`.
	 */
	public static function archiveIdleAll(): void {

		$cStructure = \structure\Structure::model()
			->select(['id', 'type', 'version'])
			->whereType(\structure\Structure::AMAP)
			->whereStatus(\structure\Structure::CLOSED)
			->where(
				new ProducerModel()
					->whereAmap(new \Sql('m1.id'))
					->whereStatus(Producer::ACTIVE)
					->existsSql()
			)
			->getCollection();

		foreach($cStructure as $eStructure) {

			try {

				\structure\StructureLib::connectDatabase($eStructure);

				self::writeInTransaction(fn() => self::archiveIdle($eStructure));

			}
			catch(\Throwable $exception) {
				trigger_error('AMAP #'.$eStructure['id'].' idle producers not archived: '.$exception->getMessage(), E_USER_WARNING);
			}

		}

	}

	/**
	 * Finit chacune des AMAP de `getFinishable()`, et rend celles qu'elle a finies.
	 */
	public static function finishAll(\structure\Structure $eStructureOnly = new \structure\Structure()): \Collection {

		$cStructureFinished = new \Collection();

		foreach(self::getFinishable($eStructureOnly) as $eStructure) {

			if(self::finish($eStructure)) {
				$cStructureFinished[$eStructure['id']] = $eStructure;
			}

		}

		return $cStructureFinished;

	}

	/**
	 * Finit l'AMAP fermée si plus rien ne la retient, et dit si elle l'a fait. Ses producteurs la
	 * quittent comme par leur propre départ (`ProducerLib::archive()`), son équipe est fermée, et elle
	 * perd sa boutique, le domaine de son site et sa connexion à Stripe, comme toute structure qui
	 * ferme (`closeStructure()` des packages shop, website et payment, qui écartent une AMAP fermée,
	 * puisqu'elle sert encore).
	 *
	 * Sa base s'ouvre avant la transaction, comme à la fermeture (`StructureLib::close()`) : le départ
	 * d'un producteur y écrit, et une migration ne joue pas dans une transaction.
	 *
	 * La structure et ses rattachements se relisent sous verrou dans la transaction, quel que soit
	 * l'appelant : deux fins de la même AMAP, la fermeture et la passe de nuit, ne s'exécutent pas
	 * ensemble. Le verrou ne retient pas un règlement qui arriverait pendant ce temps.
	 *
	 * Rien n'en sort en exception : elle est appelée après la validation de la fermeture, où une
	 * exception ferait échouer un geste déjà validé (`Module::afterCommit()`), et par la passe de
	 * nuit, qu'une AMAP ne doit pas arrêter pour les suivantes. Un échec est consigné, et l'AMAP reste
	 * dans `getFinishable()` pour la nuit suivante.
	 */
	public static function finish(\structure\Structure $eStructure): bool {

		$eStructure->expects(['id']);

		try {

			\structure\StructureLib::connectDatabase(\structure\StructureLib::getById($eStructure['id'], ['id', 'type', 'version']));

			$finished = self::writeInTransaction(fn() => self::finishInTransaction($eStructure));

		}
		catch(\Throwable $exception) {

			trigger_error('AMAP #'.$eStructure['id'].' not finished: '.$exception->getMessage(), E_USER_WARNING);

			return FALSE;

		}

		if($finished) {
			self::finishStripe($eStructure);
		}

		return $finished;

	}

	/**
	 * Une transaction défaite sur tout échec, qui remonte ensuite à l'appelant : `rollBack()` défait
	 * la pile entière (`Module::rollBack()`), et seul un appelant qui sait n'être sous aucune autre
	 * transaction, la passe de nuit ou l'après-validation de la fermeture, peut le consigner sans le
	 * relancer.
	 */
	private static function writeInTransaction(\Closure $write): mixed {

		Producer::model()->beginTransaction();

			try {
				$result = $write();
			} catch(\Throwable $exception) {
				Producer::model()->rollBack();
				throw $exception;
			}

		Producer::model()->commit();

		return $result;

	}

	private static function finishInTransaction(\structure\Structure $eStructure): bool {

		$eStructureLocked = \structure\Structure::model()
			->select(['id', 'type', 'status'])
			->whereId($eStructure)
			->option('for-update')
			->get();

		if(
			$eStructureLocked->empty() or
			$eStructureLocked->isAmap() === FALSE or
			$eStructureLocked['status'] !== \structure\Structure::CLOSED
		) {
			return FALSE;
		}

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eStructureLocked)
			->option('for-update')
			->getCollection();

		$serving = Producer::model()
			->whereAmap($eStructureLocked)
			->where(ProducerLib::getServingSql('m1.id'))
			->exists();

		if($serving) {
			return FALSE;
		}

		foreach($cProducer as $eProducer) {

			if($eProducer['status'] === Producer::ACTIVE) {
				ProducerLib::archive($eProducer);
			}

		}

		\structure\MemberLib::synchronizeStructureStatus($eStructureLocked);

		\shop\ShopLib::deleteByStructure($eStructureLocked);
		\website\WebsiteLib::deleteDomainByStructure($eStructureLocked);

		return TRUE;

	}

	/**
	 * La connexion à Stripe, après la transaction : Stripe est appelé avant que la ligne ne s'efface
	 * (`StripeLib::delete()`), et une transaction annulée ne rappellerait pas un compte délié.
	 *
	 * Un compte que porte aussi une autre structure n'est pas délié : sa déliaison couperait cette
	 * autre structure. L'AMAP garde sa ligne, et l'écart est consigné chaque nuit.
	 */
	private static function finishStripe(\structure\Structure $eStructure): void {

		try {

			\payment\ConnectedAccountLib::clearCache();

			if(\payment\PartnerLib::isLinked($eStructure, \payment\Link::STRIPE) === FALSE) {
				return;
			}

			if(\payment\ConnectedAccountLib::countShared($eStructure) > 0) {
				trigger_error('AMAP #'.$eStructure['id'].' finished but its Stripe account is shared with another structure', E_USER_WARNING);
				return;
			}

			\payment\PartnerLib::deleteByStructure($eStructure, \payment\Link::STRIPE);

		}
		catch(\Throwable $exception) {
			trigger_error('AMAP #'.$eStructure['id'].' finished but its Stripe connection was not deleted: '.$exception->getMessage(), E_USER_WARNING);
		}

	}

}
?>
