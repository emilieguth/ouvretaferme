<?php
namespace amap;

/**
 * Le solde d'un contrat, que l'archivage arrête, et le bilan d'une période que le bureau exporte. Une
 * AMAP ne clôt plus de saison (décidé le 2026-11-21, chantier sans saison) : chaque contrat se solde
 * à son archivage, par son producteur ou par le bureau une fois sa période écoulée
 * (`Contract::canArchive()`).
 */
class BalanceLib {

	/** Ce qu'une souscription hors de la cagnotte doit encore, quand elle ne doit rien (`fillOwedBySubscriptions()`). */
	private const OWED_NONE = ['sale' => 0.0, 'sales' => 0, 'invoice' => 0.0, 'invoices' => 0, 'uninvoiced' => 0.0, 'scheduled' => 0.0, 'payments' => 0];

	/**
	 * La période d'un export ne s'écrit nulle part et ne sert qu'à choisir les contrats : elle se
	 * contrôle ici et non par `build()`, comme celle du relevé bancaire (`bank\StatementLib::checkPeriod()`).
	 * Les fails se posent sous « Période », que le panneau nomme par ses deux champs.
	 *
	 * Le même contrôle que celui du relevé, sous les clés de l'AMAP, parce que le dépôt n'en a pas de
	 * commun : chaque formulaire à deux dates porte le sien, sous les clés de son module (`to` après
	 * `from` dans `hr\Absence`, `hr\Presence`, `selling\Archive`, `cash\Archive`, `endAt` après
	 * `startAt` dans `Membership`, `Subscription`, `learning\DateSequence`, `endDate` après
	 * `startDate` dans `subscription\Subscription`, `aid\Edition`). Un fail se traduit dans l'`AlertUi`
	 * du package qui le nomme.
	 */
	public static function checkPeriod(mixed $startAt, mixed $endAt): void {

		$isStartValid = \Filter::check('date', $startAt);
		$isEndValid = \Filter::check('date', $endAt);

		if($isStartValid === FALSE) {
			\Fail::log('Balance::startAt.check');
		}

		if($isEndValid === FALSE) {
			\Fail::log('Balance::endAt.check');
		}

		if($isStartValid and $isEndValid and $endAt < $startAt) {
			\Fail::log('Balance::endAt.consistency');
		}

	}

	/**
	 * La période que le bilan et le panneau d'export proposent, et que l'export prend quand aucune borne
	 * ne lui est envoyée : l'année civile en cours, et du 1er janvier au 31 mars l'année précédente
	 * (décidé le 2026-12-06). Elle ne dépend pas des distributions : une AMAP née dans l'année, ou qui
	 * n'en a aucune, reçoit la même.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function getPeriodDefault(): array {

		$year = \Clock::year();

		if((int)\Clock::format('n') <= 3) {
			$year--;
		}

		return [$year.'-01-01', $year.'-12-31'];

	}

	/**
	 * Les contrats publiés que livrent les producteurs de l'AMAP sur la période, avec ce que leurs
	 * adhérents se sont engagés à régler. Chacun porte les jours qu'il livre (`dates`), combien tombent
	 * dans la période (`datesInPeriod`), s'il y tient en entier (`fits`), ses souscriptions
	 * (`subscriptions`), son engagé (`engaged`) et la part de la période (`engagedInPeriod`).
	 *
	 * La période d'un contrat est une date libre, que le formulaire propose sans l'imposer : c'est ce
	 * qu'il livre qui le place dans la période. Un contrat qui ne livre aucune date se place par sa
	 * période, et ne compte que s'il y tient. Un brouillon n'en fait pas partie. Un contrat dont la
	 * période finit avant y entre encore quand un de ses paniers y est reporté.
	 *
	 * Un contrat qui déborde entre dans la période au prorata des dates qu'il y livre (arbitrage C1 de
	 * G9-29, repris pour une période libre). Les cagnottes n'y sont pas : leur solde est celui d'un
	 * producteur et jamais d'un contrat.
	 */
	public static function getByPeriod(\structure\Structure $eStructure, string $startAt, string $endAt): \Collection {

		// Un panier ne se reporte que sur une distribution active.
		$cDistribution = DistributionLib::getByAmapBetween($eStructure, $startAt, $endAt);

		$cContract = Contract::model()
			->select(Contract::getSelection())
			->whereProducer('IN', new ProducerModel()->select('id')->whereAmap($eStructure)->getSql())
			->whereStatus('!=', Contract::DRAFT)
			->or(
				fn() => $this
					->whereStartAt('<=', $endAt)
					->whereEndAt('>=', $startAt),
				fn() => $this->whereId('IN', new SubscriptionModel()
					->select('contract')
					->whereId('IN', new SubscriptionDistributionModel()->select('subscription')->wherePostponedTo('IN', $cDistribution)->getSql('t'))
					->getSql())
			)
			->sort(['name' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

		$dates = self::getDatesByContracts($cContract);

		foreach($cContract as $eContract) {

			$eContract['dates'] = $dates[$eContract['id']];

			if($eContract['dates'] === []) {
				$bounds = [$eContract['startAt'], $eContract['endAt']];
				$eContract['datesInPeriod'] = 0;
			} else {
				$bounds = [min($eContract['dates']), max($eContract['dates'])];
				$eContract['datesInPeriod'] = count(array_filter($eContract['dates'], fn(string $date) => ($date >= $startAt and $date <= $endAt)));
			}

			$eContract['fits'] = ($bounds[0] >= $startAt and $bounds[1] <= $endAt);

		}

		$cContract = $cContract->find(fn(Contract $eContract) => ($eContract['fits'] or $eContract['datesInPeriod'] > 0));

		foreach($cContract as $eContract) {
			$eContract['subscriptions'] = 0;
			$eContract['engaged'] = 0.0;
		}

		$cSubscription = self::getSubscriptions($cContract);
		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		foreach($cSubscription as $eSubscription) {
			$eContract = $cContract[$eSubscription['contract']['id']];
			$eContract['subscriptions']++;
			// Chaque souscription au centime de ses échéances, puis la somme exacte : l'engagé du contrat
			// est ce que ses adhérents règlent, 10,005 € comptant pour les 10,01 € facturés.
			$eContract['engaged'] = SubscriptionLib::getAmountSum($eContract['engaged'], SubscriptionPaymentLib::getAmountPlanned($eSubscription['amount']));
		}

		foreach($cContract as $eContract) {
			$eContract['engagedInPeriod'] = $eContract['fits'] ?
				$eContract['engaged'] :
				round($eContract['engaged'] * $eContract['datesInPeriod'] / count($eContract['dates']), 2);
		}

		return $cContract;

	}

	/**
	 * Ce qui reste ouvert sur ce contrat, que le panneau d'archivage montre avant le geste, une rangée
	 * par point (`BalanceUi::getOpenTable()`) :
	 * - les cagnottes qui n'ont pas réglé des distributions déjà livrées de ce contrat
	 *   (`cCustomerUnpaid`, `SaleLib::getWalletUnpaidBySubscriptions()`), sur les seules lignes du
	 *   contrat : le solde de la cagnotte est commun aux contrats du producteur et à sa boutique ;
	 * - les ventes et factures livrées qui restent à régler, pour ce qui en reste dû, hors des
	 *   distributions annulées (`salesUnpaidByCustomer`, `getSalesOwed()`), comme au bilan ;
	 * - les échéances échues que le producteur n'a pas notées réglées (`scheduledUnpaidByProducer`) ;
	 * - les paniers non retirés (`notCollectedByProducer`,
	 *   `SubscriptionDistributionLib::countNotCollectedBySubscriptions()`) ;
	 * - les dates de la période proposées au producteur, auxquelles il n'a pas répondu
	 *   (`cDistributionHolderProposed`).
	 *
	 * Rien de cela ne bloque : une cagnotte se recharge et une échéance se règle aussi après
	 * l'archivage. Un contrat n'a qu'un producteur : les échéances et les paniers tiennent en une
	 * rangée, les ventes en une par adhérent.
	 */
	public static function getOpenByContract(Contract $eContract): array {

		$eContract->expects(['id', 'startAt', 'endAt', 'producer' => ['amap']]);

		$cContract = new \Collection([$eContract['id'] => clone $eContract]);

		$cSubscription = self::getSubscriptions($cContract);
		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);

		[
			'cCustomerUnpaid' => $cCustomerUnpaid,
			'cItemOwed' => $cItemOwed,
			'cSubscriptionScheduledUnpaid' => $cSubscriptionScheduledUnpaid
		] = self::getUnpaidBySubscriptions($cContract, $cSubscription, $eContract['producer']);

		$salesUnpaid = self::getSalesOwed($cSubscription, $cItemOwed);

		$notCollected = SubscriptionDistributionLib::countNotCollectedBySubscriptions($cSubscription);
		$cSubscriptionNotCollected = $cSubscription->find(fn(Subscription $eSubscription) => isset($notCollected[$eSubscription['id']]));

		foreach($cSubscriptionNotCollected as $eSubscription) {
			$eSubscription['notCollected'] = $notCollected[$eSubscription['id']];
		}

		// La rangée de la date nomme le producteur. Sa sous-sélection se remplace, `+` garderait celle du module.
		$selectionHolder = DistributionHolder::getSelection();
		$selectionHolder['producer'] = ['producer' => ['name']];

		$cDistributionHolderProposed = DistributionHolder::model()
			->select($selectionHolder)
			->join(Distribution::model(), 'm2.id = m1.distribution')
			->join(\shop\Date::model(), 'm3.id = m2.shopDate')
			->where('m1.producer', $eContract['producer'])
			->where('m1.status', DistributionHolder::PROPOSED)
			->where('m2.status', Distribution::ACTIVE)
			->where('m3.deliveryDate', '>=', $eContract['startAt'])
			->where('m3.deliveryDate', '<=', $eContract['endAt'])
			->getCollection();

		$cDistributionHolderProposed->sort(fn(DistributionHolder $e1, DistributionHolder $e2) => $e1['distribution']['shopDate']['deliveryDate'] <=> $e2['distribution']['shopDate']['deliveryDate']);

		$salesUnpaidByCustomer = self::groupSalesUnpaid($salesUnpaid);
		$scheduledUnpaidByProducer = self::groupScheduledUnpaid($cSubscriptionScheduledUnpaid);
		$notCollectedByProducer = self::groupNotCollected($cSubscriptionNotCollected);

		return [
			'cCustomerUnpaid' => $cCustomerUnpaid,
			'cDistributionHolderProposed' => $cDistributionHolderProposed,
			'salesUnpaidByCustomer' => $salesUnpaidByCustomer,
			'scheduledUnpaidByProducer' => $scheduledUnpaidByProducer,
			'notCollectedByProducer' => $notCollectedByProducer
		];

	}

	/**
	 * Ce que ce contrat laisse à régler, pour le panneau qui refuse la fermeture de l'AMAP
	 * (`CloseLib::fillProducersServing()`), sur les souscriptions de l'archivage (`getSubscriptions()`) :
	 * - les cagnottes qui n'ont pas réglé des distributions déjà livrées (`cCustomerUnpaid`, comme
	 *   `getOpenByContract()`) ;
	 * - les souscriptions qui doivent encore, chacune avec ce qu'elle doit (`owed`,
	 *   `fillOwedBySubscriptions()`) et ses échéances échues non notées réglées (`cSubscriptionPayment`).
	 *
	 * Sur un contrat qui court encore, ni fini ni archivé (`Contract::getStage()`), seules les échéances
	 * et les cagnottes : les ventes, les factures et ce qui reste à facturer ne s'y disent pas au
	 * bureau, que l'onglet Règlements borne aux cagnottes (`SubscriptionPaymentLib::getCustomersForCollective()`).
	 *
	 * Ne regarde pas qui lit : l'appelant s'en charge.
	 *
	 * @return array{cCustomerUnpaid: \Collection, cSubscription: \Collection}
	 */
	public static function getUnpaidByContract(Contract $eContract): array {

		$eContract->expects(['id', 'status', 'startAt', 'endAt', 'producer' => ['amap']]);

		$cContract = new \Collection([$eContract['id'] => clone $eContract]);

		$cSubscription = self::getSubscriptions($cContract);

		[
			'cCustomerUnpaid' => $cCustomerUnpaid,
			'cItemOwed' => $cItemOwed,
			'cSubscriptionScheduledUnpaid' => $cSubscriptionScheduledUnpaid
		] = self::getUnpaidBySubscriptions($cContract, $cSubscription, $eContract['producer']);

		// Comme le bilan (`getByContract()`) : une souscription qui ne doit rien hors de la cagnotte n'en
		// reçoit pas.
		foreach($cSubscription as $eSubscription) {
			$eSubscription['owed'] = NULL;
		}

		self::fillOwedBySubscriptions($cSubscription, $cItemOwed, $cSubscriptionScheduledUnpaid);

		$finished = in_array($eContract->getStage(), [Contract::STAGE_FINISHED, Contract::ARCHIVED], TRUE);

		foreach($cSubscription as $eSubscription) {

			$eSubscription['cSubscriptionPayment'] = $cSubscriptionScheduledUnpaid->offsetExists($eSubscription['id']) ?
				$cSubscriptionScheduledUnpaid[$eSubscription['id']]['cSubscriptionPayment'] :
				new \Collection();

			if($eSubscription['owed'] !== NULL and $finished === FALSE) {
				$eSubscription['owed'] = array_merge($eSubscription['owed'], ['sale' => 0.0, 'sales' => 0, 'invoice' => 0.0, 'invoices' => 0, 'uninvoiced' => 0.0]);
			}

		}

		return [
			'cCustomerUnpaid' => $cCustomerUnpaid,
			'cSubscription' => $cSubscription->find(fn(Subscription $eSubscription) => (
				$eSubscription['owed'] !== NULL and
				$eSubscription['owed']['sale'] + $eSubscription['owed']['invoice'] + $eSubscription['owed']['uninvoiced'] + $eSubscription['owed']['scheduled'] > 0.0
			))
		];

	}

	/**
	 * Le contrat a-t-il un bilan ? Archivé, et livrant au moins une date (`hasDates()`) : un contrat
	 * ouvert ou en brouillon n'est pas soldé, et un contrat qui ne livre rien n'aurait rien à dire.
	 * L'onglet Bilan et son export le lisent, par la règle de `fillBalanceByContracts()`.
	 */
	public static function hasByContract(Contract $eContract): bool {

		self::fillBalanceByContracts(new \Collection([$eContract['id'] => $eContract]));

		return $eContract['hasBalance'];

	}

	/**
	 * `hasBalance` sur chaque contrat de la liste : archivé, et livrant au moins une date. Le tableau
	 * des terminés y lit le bouton « Bilan » d'un archivé, qui mène à l'onglet que la fiche ouvre par
	 * `hasByContract()`. Une lecture pour toute la liste, et aucune quand elle n'a pas d'archivé : un
	 * contrat ouvert ne coûte rien aux autres onglets de la fiche.
	 */
	public static function fillBalanceByContracts(\Collection $cContract): void {

		$cContractArchived = $cContract->find(fn(Contract $eContract) => $eContract['status'] === Contract::ARCHIVED);

		$dates = self::getDatesByContracts($cContractArchived);

		foreach($cContract as $eContract) {
			$eContract['hasBalance'] = ($eContract['status'] === Contract::ARCHIVED and $dates[$eContract['id']] !== []);
		}

	}

	/**
	 * Le contrat livre-t-il au moins une date (`getDatesByContracts()`), quel que soit son état : le
	 * panneau d'archivage le lit avant que le contrat soit archivé, pour savoir s'il aura un bilan à
	 * envoyer.
	 */
	public static function hasDates(Contract $eContract): bool {

		$eContract->expects(['id']);

		return (self::getDatesByContracts(new \Collection([$eContract['id'] => $eContract]))[$eContract['id']] !== []);

	}

	/**
	 * Ce que chaque contrat publié d'une liste a signé et livré, pour la page des contrats du moment :
	 * les chiffres `signed` et `deliveredAmount` du bilan (`getByContract()`), sur les mêmes
	 * souscriptions et par les mêmes lectures, faites une fois pour toute la liste et non une par
	 * contrat. La somme du signé est celle de `getByContract()`, et `ContractListFiguresTest` les tient
	 * égales.
	 *
	 * Sans cagnotte : ces montants sont ceux du contrat, que le bilan montre à tout lecteur du contrat.
	 * Un brouillon n'a ni souscription ni montant, et reçoit `NULL`.
	 */
	public static function fillAmountsByContracts(\Collection $cContract): void {

		foreach($cContract as $eContract) {
			$eContract['signed'] = NULL;
			$eContract['deliveredAmount'] = NULL;
		}

		// Sans clone : les montants se posent sur les contrats de la liste.
		$cContractPublished = $cContract->find(fn(Contract $eContract) => $eContract['status'] !== Contract::DRAFT, clone: FALSE);

		if($cContractPublished->empty()) {
			return;
		}

		// La sélection du bilan relit le rattachement et ses deux structures, que la page a déjà lus :
		// trois requêtes de plus, contre une seconde sélection à tenir égale à celle de `getByContract()`.
		$cSubscription = self::getSubscriptions($cContractPublished, canceledWithoutDates: TRUE);

		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillDeliveredBySubscriptions($cSubscription);

		// Un contrat publié sans souscription signe et livre 0.
		$amounts = array_fill_keys($cContractPublished->getIds(), ['signed' => [], 'deliveredAmount' => []]);

		foreach($cSubscription as $eSubscription) {

			$contract = $eSubscription['contract']['id'];

			// Le montant au centime de ses échéances, comme le signé de `getByContract()`.
			$amounts[$contract]['signed'][] = SubscriptionPaymentLib::getAmountPlanned($eSubscription['amount']);
			$amounts[$contract]['deliveredAmount'][] = $eSubscription['deliveredAmount'];

		}

		foreach($cContractPublished as $eContract) {

			$eContract['signed'] = round(array_sum($amounts[$eContract['id']]['signed']), 2);
			$eContract['deliveredAmount'] = round(array_sum($amounts[$eContract['id']]['deliveredAmount']), 2);

		}

	}

	/**
	 * Le bilan d'un contrat archivé (`hasByContract()`), lu par le producteur comme par le collectif.
	 *
	 * Une ligne par souscription engagée, résiliée sans date comprise (`getSubscriptions()`), qui porte :
	 * - ce qu'elle a livré (`delivered`, `deliveredAmount`, `fillDeliveredBySubscriptions()`) ;
	 * - ce qu'elle a signé (`signed`), son montant du jour (arbitrage T3 de G9-29) : une date annulée
	 *   sort du montant ;
	 * - pour une souscription réglée par la cagnotte, la cagnotte de l'adhérent chez le producteur
	 *   (`eCustomerWallet`, `WalletLib::getByContracts()`) et ce que la souscription laisse à régler
	 *   sur les ventes déjà livrées (`unpaid`, `SaleLib::getWalletUnpaidBySubscriptions()`), vide et
	 *   `NULL` sinon ;
	 * - pour une souscription réglée autrement, ce qu'elle doit encore au producteur, à la distribution,
	 *   sur facture ou sous l'échéancier (`owed`, `fillOwedBySubscriptions()`), `NULL` sinon.
	 *
	 * Le solde de la cagnotte n'est pas celui du contrat : la fiche qui la porte sert aussi la boutique
	 * du producteur et les autres AMAP qu'il livre. Il ne se lit donc qu'avec `$wallets`, que l'appelant
	 * pose d'après le lecteur (`Contract::canReadWallets()`) ; sans lui, ni cagnotte ni rien de ce que
	 * l'adhérent doit au producteur. Ce qui reste à régler, lui, est borné au contrat : il ne somme
	 * que les lignes du contrat sur les ventes livrées.
	 *
	 * Les chiffres (`figures`) somment les lignes, et comptent les paniers livrés par formule
	 * (`formulas`). `unpaid` vaut `NULL` quand aucune souscription ne se lit réglée par la cagnotte, et
	 * `owed`, ce qui est à régler hors de la cagnotte sans ce qui reste à facturer, quand aucune ne se
	 * lit réglée autrement.
	 * Les livraisons reportées (`cDistributionHolderPostponed`) et annulées
	 * (`cDistributionHolderWithdrawn`) de la période se disent sous le tableau.
	 *
	 * Le contrat est copié avant `WalletLib::getByContracts()`, qui le pose sur les souscriptions qu'il
	 * lit : la fiche qui appelle garde le sien.
	 */
	public static function getByContract(Contract $eContract, bool $wallets): array {

		$eContract->expects(['id', 'profile', 'startAt', 'endAt', 'producer']);

		$cContract = new \Collection([$eContract['id'] => clone $eContract]);

		$cSubscription = self::getSubscriptions($cContract, canceledWithoutDates: TRUE);

		SubscriptionLib::fillContractProducts($cSubscription);
		SubscriptionDistributionLib::fillAmountsBySubscriptions($cSubscription);
		SubscriptionDistributionLib::fillDeliveredBySubscriptions($cSubscription);

		$cCustomerWallet = $wallets ? WalletLib::getByContracts(WalletLib::findContracts($cContract)) : new \Collection();

		foreach($cSubscription as $eSubscription) {

			// Le montant au centime de ses échéances, comme l'engagé de `getByPeriod()` et le signé de la page
			// des contrats (`fillAmountsByContracts()`).
			$eSubscription['signed'] = SubscriptionPaymentLib::getAmountPlanned($eSubscription['amount']);

			// Cherchée par la souscription et non par la fiche : la cagnotte ne règle que les souscriptions
			// qu'elle a lues (`getByContracts()`), le mode se lisant souscription par souscription, et une
			// dérogation en fait sortir un adhérent.
			$eSubscription['eCustomerWallet'] = $cCustomerWallet->find(
				fn(\selling\Customer $eCustomer) => $eCustomer['cSubscription']->offsetExists($eSubscription['id']),
				limit: 1,
				default: new \selling\Customer()
			);

		}

		$cSubscriptionWallet = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['eCustomerWallet']->notEmpty());
		$unpaid = SaleLib::getWalletUnpaidBySubscriptions($cSubscriptionWallet);

		foreach($cSubscription as $eSubscription) {
			$eSubscription['unpaid'] = $cSubscriptionWallet->offsetExists($eSubscription['id']) ? $unpaid[$eSubscription['id']] : NULL;
			$eSubscription['owed'] = NULL;
		}

		// Ce que l'adhérent doit au producteur hors de la cagnotte passe la même porte que la cagnotte :
		// ses lignes et ses échéances ne se lisent qu'ici.
		if($wallets) {
			self::fillOwedBySubscriptions($cSubscription, self::getOwedHeld($cSubscription), self::getScheduledUnpaid($cSubscription));
		}

		// À facturer n'est pas encore à régler.
		$owed = NULL;

		foreach($cSubscription as $eSubscription) {

			if($eSubscription['owed'] !== NULL) {
				$owed = SubscriptionLib::getAmountSum($owed ?? 0.0, $eSubscription['owed']['sale'], $eSubscription['owed']['invoice'], $eSubscription['owed']['scheduled']);
			}

		}

		$formulas = [];

		foreach($cSubscription as $eSubscription) {

			if($eSubscription['product']->empty()) {
				continue;
			}

			$product = $eSubscription['product']['id'];

			$formulas[$product] ??= ['name' => $eSubscription['product']['name'], 'delivered' => 0];
			$formulas[$product]['delivered'] += $eSubscription['delivered'];

		}

		[$cDistributionHolderPostponed, $cDistributionHolderWithdrawn] = self::getChangesByContract($eContract);

		return [
			'cSubscription' => $cSubscription,
			'figures' => [
				'delivered' => array_sum($cSubscription->getColumn('delivered')),
				'formulas' => array_values($formulas),
				'deliveredAmount' => round(array_sum($cSubscription->getColumn('deliveredAmount')), 2),
				'signed' => round(array_sum($cSubscription->getColumn('signed')), 2),
				'unpaid' => $cSubscriptionWallet->empty() ? NULL : round(array_sum($unpaid), 2),
				'owed' => $owed
			],
			'wallets' => $wallets,
			'cDistributionHolderPostponed' => $cDistributionHolderPostponed,
			'cDistributionHolderWithdrawn' => $cDistributionHolderWithdrawn
		];

	}

	/**
	 * Le bilan du contrat qui vient d'être archivé, à son producteur, au nom de l'AMAP, comme l'annonce
	 * de nouvelles distributions (`DistributionLib::notifyCreated()`), et la réponse va au bureau.
	 * Seul l'archivage l'appelle (`ContractLib::archive()`), après l'écriture qui a soldé le contrat.
	 */
	public static function sendProducer(Contract $eContract): void {

		$eContract->expects(['producer' => ['amap' => ['name', 'legalEmail'], 'producer' => ['legalEmail']]]);

		// L'e-mail ne va qu'au producteur, qui tient ces cagnottes.
		$figures = self::getByContract($eContract, wallets: TRUE)['figures'];

		new \mail\SendLib()
			->setStructure($eContract['producer']['amap'])
			->setFromName($eContract['producer']['amap']['name'])
			->setTo($eContract['producer']['producer']['legalEmail'])
			->setReplyTo($eContract['producer']['amap']['legalEmail'])
			->setContent(...MailUi::getContractBalanceMail($eContract, $figures))
			->send();

	}

	/**
	 * Pose sur chaque distribution passée si un contrat archivé la livre (`hasContractArchived`), ce
	 * que lit `Distribution::acceptContractsOpen()` : un producteur désigné ce jour-là, dont un contrat
	 * archivé couvre la date par sa période. Désigné quoi qu'il en ait fait
	 * (`DistributionHolder::getStatusesDesignated()`), une livraison annulée ou reportée comptant au
	 * bilan.
	 *
	 * Une date à venir ne se verrouille pas : le producteur peut archiver un contrat en cours
	 * (`Contract::acceptArchive()` ne lit que l'état), et la date qu'il partage avec les autres
	 * producteurs doit rester au bureau. Le bilan n'arrête que ce qui est passé, et la clôture ne
	 * verrouillait aussi qu'une saison finie (relectures du plan du lot 3, le 2026-11-21).
	 */
	public static function fillArchivedByDistributions(\Collection $cDistribution): void {

		$archived = [];

		if($cDistribution->notEmpty()) {

			$archived = DistributionHolder::model()
				->select(['distribution'])
				->join(Distribution::model(), 'm2.id = m1.distribution')
				->join(\shop\Date::model(), 'm3.id = m2.shopDate')
				->join(Contract::model(), 'm4.producer = m1.producer AND m3.deliveryDate BETWEEN m4.startAt AND m4.endAt')
				->where('m1.distribution', 'IN', $cDistribution)
				->where('m1.status', 'IN', DistributionHolder::getStatusesDesignated())
				->where('m4.status', Contract::ARCHIVED)
				->where(ContractExclusion::getNotExcludedSql('m4.id', 'm1.distribution'))
				->where('m3.deliveryDate', '<', \Clock::date())
				->getCollection()
				->getColumnCollection('distribution')
				->getIds();

		}

		foreach($cDistribution as $eDistribution) {
			$eDistribution['hasContractArchived'] = in_array($eDistribution['id'], $archived, TRUE);
		}

	}

	/**
	 * Refuse le geste quand une de ces dates est livrée par un contrat archivé
	 * (`Distribution::acceptContractsOpen()`), avec un message qui le dit.
	 */
	public static function checkOpenByDistributions(\Collection $cDistribution): void {

		self::fillArchivedByDistributions($cDistribution);

		foreach($cDistribution as $eDistribution) {

			if($eDistribution->acceptContractsOpen() === FALSE) {
				throw new \FailAction('amap\Distribution::contractArchived');
			}

		}

	}

	/**
	 * Les jours que livre chaque contrat, un par date au contrat (`DistributionHolder::getInContractSql()`),
	 * indexés par contrat. Une date que le producteur a reportée compte au jour où ses paniers sont
	 * servis (`SubscriptionDistribution.postponedTo`), et une seule fois : un panier reporté appartient à
	 * la période de sa nouvelle date (arbitrage C1 de G9-29).
	 *
	 * Une date reportée dont aucune souscription ne porte le report ne livre rien, et ne compte pas.
	 */
	private static function getDatesByContracts(\Collection $cContract): array {

		$dates = array_fill_keys($cContract->getIds(), []);

		if($cContract->empty()) {
			return $dates;
		}

		$cContractDate = Contract::model()
			->select([
				'id',
				'distribution' => new \Sql('m3.id', 'int'),
				'deliveryDate' => new \Sql('m4.deliveryDate'),
				'holderStatus' => new \Sql('m2.status')
			])
			->join(DistributionHolder::model(), 'm2.producer = m1.producer')
			->join(Distribution::model(), 'm3.id = m2.distribution')
			->join(\shop\Date::model(), 'm4.id = m3.shopDate AND m4.deliveryDate BETWEEN m1.startAt AND m1.endAt')
			->where('m1.id', 'IN', $cContract)
			->where(DistributionHolder::getInContractSql('m3', 'm2'))
			->where(ContractExclusion::getNotExcludedSql('m1.id', 'm3.id'))
			->getCollection();

		$postponed = [];

		foreach($cContractDate as $eContractDate) {
			if($eContractDate['holderStatus'] === DistributionHolder::POSTPONED) {
				$postponed[] = $eContractDate['distribution'];
			}
		}

		$postponedTo = array_fill_keys($cContract->getIds(), []);

		if($postponed !== []) {

			$cSubscriptionDistribution = SubscriptionDistribution::model()
				->select([
					'distribution',
					'contract' => new \Sql('m2.contract', 'int'),
					'postponedAt' => new \Sql('MIN(m4.deliveryDate)')
				])
				->join(Subscription::model(), 'm2.id = m1.subscription')
				->join(Distribution::model(), 'm3.id = m1.postponedTo')
				->join(\shop\Date::model(), 'm4.id = m3.shopDate')
				->where('m1.distribution', 'IN', $postponed)
				->where('m2.contract', 'IN', $cContract)
				->group([new \Sql('m1.distribution'), new \Sql('m2.contract')])
				->getCollection();

			foreach($cSubscriptionDistribution as $eSubscriptionDistribution) {
				$postponedTo[$eSubscriptionDistribution['contract']][$eSubscriptionDistribution['distribution']['id']] = $eSubscriptionDistribution['postponedAt'];
			}

		}

		foreach($cContractDate as $eContractDate) {

			$contract = $eContractDate['id'];

			if($eContractDate['holderStatus'] === DistributionHolder::POSTPONED) {

				if(array_key_exists($eContractDate['distribution'], $postponedTo[$contract])) {
					$dates[$contract][] = $postponedTo[$contract][$eContractDate['distribution']];
				}

			} else {
				$dates[$contract][] = $eContractDate['deliveryDate'];
			}

		}

		return $dates;

	}

	/**
	 * Les ventes et factures livrées et non réglées, une rangée par adhérent, avec les champs des
	 * échéances : la somme de ses pièces, leur nombre, et les jours de la première et de la dernière.
	 * La vente se date du jour où elle est livrée, la facture du jour où elle est émise, et chaque
	 * pièce compte le montant de ses lignes de l'AMAP.
	 *
	 * @return list<array{eProducer: Producer, eCustomer: \selling\Customer, dateFirst: string, dateLast: string, sales: int, amount: float}>
	 */
	private static function groupSalesUnpaid(array $salesUnpaid): array {

		$groups = [];

		foreach($salesUnpaid as $saleUnpaid) {

			$eSubscription = $saleUnpaid['cSubscription']->first();
			$eProducer = $eSubscription['contract']['producer'];
			$eCustomer = $eSubscription['customer'];

			// La pièce qui règle est une vente ou une facture, chacune datée à sa façon.
			$date = ($saleUnpaid['payer'] instanceof \selling\Invoice) ? $saleUnpaid['payer']['date'] : $saleUnpaid['payer']['deliveredAt'];

			$key = $eProducer['id'].'-'.$eCustomer['id'];

			$groups[$key] ??= ['eProducer' => $eProducer, 'eCustomer' => $eCustomer, 'dateFirst' => $date, 'dateLast' => $date, 'sales' => 0, 'amount' => 0.0];

			$groups[$key]['dateFirst'] = min($groups[$key]['dateFirst'], $date);
			$groups[$key]['dateLast'] = max($groups[$key]['dateLast'], $date);
			$groups[$key]['sales']++;
			$groups[$key]['amount'] += $saleUnpaid['amount'];

		}

		$collator = \L::getCollator(TRUE);

		return self::sortByProducer($groups, fn(array $group1, array $group2) => (
			$collator->compare($group1['eCustomer']->getName(), $group2['eCustomer']->getName()) ?:
			($group1['eCustomer']['id'] <=> $group2['eCustomer']['id'])
		));

	}

	/**
	 * Les échéances échues non notées réglées, une rangée par producteur avec leur somme : chaque
	 * adhérent avec la somme de ses échéances, et les jours de la première et de la dernière.
	 *
	 * @return list<array{eProducer: Producer, dateFirst: string, dateLast: string, payments: int, amount: float, items: list<array{eCustomer: \selling\Customer, amount: float}>}>
	 */
	private static function groupScheduledUnpaid(\Collection $cSubscription): array {

		$groups = [];

		foreach($cSubscription as $eSubscription) {

			$eProducer = $eSubscription['contract']['producer'];
			$cSubscriptionPayment = $eSubscription['cSubscriptionPayment'];

			$dates = $cSubscriptionPayment->getColumn('dueAt');

			$groups[$eProducer['id']] ??= ['eProducer' => $eProducer, 'dateFirst' => min($dates), 'dateLast' => max($dates), 'payments' => 0, 'amount' => 0.0, 'items' => []];

			$groups[$eProducer['id']]['dateFirst'] = min($groups[$eProducer['id']]['dateFirst'], ...$dates);
			$groups[$eProducer['id']]['dateLast'] = max($groups[$eProducer['id']]['dateLast'], ...$dates);
			$groups[$eProducer['id']]['payments'] += $cSubscriptionPayment->count();
			$groups[$eProducer['id']]['amount'] += $eSubscription['scheduledUnpaid'];
			$groups[$eProducer['id']]['items'][] = ['eCustomer' => $eSubscription['customer'], 'amount' => $eSubscription['scheduledUnpaid']];

		}

		return self::sortByProducer($groups);

	}

	/**
	 * Les paniers non retirés, une rangée par producteur : chaque adhérent avec son nombre de paniers.
	 *
	 * @return list<array{eProducer: Producer, baskets: int, items: list<array{eCustomer: \selling\Customer, baskets: int}>}>
	 */
	private static function groupNotCollected(\Collection $cSubscription): array {

		$groups = [];

		foreach($cSubscription as $eSubscription) {

			$eProducer = $eSubscription['contract']['producer'];

			$groups[$eProducer['id']] ??= ['eProducer' => $eProducer, 'baskets' => 0, 'items' => []];
			$groups[$eProducer['id']]['baskets'] += $eSubscription['notCollected'];
			$groups[$eProducer['id']]['items'][] = ['eCustomer' => $eSubscription['customer'], 'baskets' => $eSubscription['notCollected']];

		}

		return self::sortByProducer($groups);

	}

	/** Les rangées triées par nom de producteur, puis par `$then` pour un même producteur. */
	private static function sortByProducer(array $groups, ?\Closure $then = NULL): array {

		$collator = \L::getCollator(TRUE);

		usort($groups, fn(array $group1, array $group2) => (
			$collator->compare($group1['eProducer']['producer']['name'], $group2['eProducer']['producer']['name']) ?:
			($group1['eProducer']['id'] <=> $group2['eProducer']['id']) ?:
			($then === NULL ? 0 : $then($group1, $group2))
		));

		return $groups;

	}

	/**
	 * Ce que doivent ces souscriptions d'un même rattachement, lu une fois pour l'archivage et pour le
	 * panneau de la fermeture : les cagnottes (`getWalletUnpaid()`), les lignes livrées à régler
	 * (`getOwedHeld()`) et les échéances échues (`getScheduledUnpaid()`).
	 *
	 * @return array{cCustomerUnpaid: \Collection, cItemOwed: \Collection, cSubscriptionScheduledUnpaid: \Collection}
	 */
	private static function getUnpaidBySubscriptions(\Collection $cContract, \Collection $cSubscription, Producer $eProducer): array {

		return [
			'cCustomerUnpaid' => self::getWalletUnpaid($cContract, $cSubscription, $eProducer),
			'cItemOwed' => self::getOwedHeld($cSubscription),
			'cSubscriptionScheduledUnpaid' => self::getScheduledUnpaid($cSubscription)
		];

	}

	/**
	 * Les souscriptions de l'échéancier qui ont des échéances échues que le producteur n'a pas notées
	 * réglées, chacune avec ces échéances (`cSubscriptionPayment`) et leur
	 * somme (`scheduledUnpaid`), dans l'ordre des souscriptions. Les souscriptions rendues sont celles
	 * de `$cSubscription` : `unpaid` y est déjà ce que la cagnotte laisse à régler (`getByContract()`).
	 */
	private static function getScheduledUnpaid(\Collection $cSubscription): \Collection {

		$cSubscriptionScheduled = $cSubscription->find(fn(Subscription $eSubscription) => Contract::isScheduleMode(SubscriptionLib::getPaymentMode($eSubscription)[0]));

		if($cSubscriptionScheduled->empty()) {
			return new \Collection();
		}

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'subscription', 'dueAt', 'amount'])
			->whereSubscription('IN', $cSubscriptionScheduled)
			->whereDueAt('<=', \Clock::date())
			->wherePaidAt(NULL)
			->whereAmount('>', 0)
			->sort(['dueAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		foreach($cSubscriptionScheduled as $eSubscription) {
			$eSubscription['cSubscriptionPayment'] = new \Collection();
			$eSubscription['scheduledUnpaid'] = 0.0;
		}

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {

			$eSubscription = $cSubscriptionScheduled[$eSubscriptionPayment['subscription']['id']];

			$eSubscription['cSubscriptionPayment'][$eSubscriptionPayment['id']] = $eSubscriptionPayment;
			$eSubscription['scheduledUnpaid'] = SubscriptionLib::getAmountSum($eSubscription['scheduledUnpaid'], $eSubscriptionPayment['amount']);

		}

		return $cSubscriptionScheduled->find(fn(Subscription $eSubscription) => $eSubscription['cSubscriptionPayment']->notEmpty());

	}

	/**
	 * Pose sur chaque souscription qui ne se règle pas par la cagnotte (`SubscriptionLib::getPaymentMode()`)
	 * ce qu'elle doit encore au producteur (`owed`), comme son onglet Règlements le compte :
	 * - `sale` et `sales`, à chaque distribution, ce que doivent ses lignes livrées et le nombre de
	 *   ventes qui les portent, hors des distributions annulées (`getOwedHeld()`) ;
	 * - `invoice` et `invoices`, sur facture, de même pour les factures émises ;
	 * - `uninvoiced`, sur facture, ses lignes livrées qu'aucune facture émise ne porte ;
	 * - `scheduled` et `payments`, sous l'échéancier, les échéances arrivées que le producteur
	 *   n'a pas notées réglées (`getScheduledUnpaid()`).
	 * Une souscription par la cagnotte garde `owed` à `NULL`. Les lignes et les échéances se lisent
	 * chez l'appelant, qui en sert aussi ses autres rangées.
	 */
	private static function fillOwedBySubscriptions(\Collection $cSubscription, \Collection $cItemOwed, \Collection $cSubscriptionScheduledUnpaid): void {

		$owed = [];
		$payers = [];

		foreach($cItemOwed as $eItem) {

			$subscription = $eItem['subscription']['id'];

			$owed[$subscription] ??= self::OWED_NONE;

			if($eItem['ePayer']->empty()) {
				$owed[$subscription]['uninvoiced'] = SubscriptionLib::getAmountSum($owed[$subscription]['uninvoiced'], $eItem['netPriceIncludingVat']);
				continue;
			}

			if($eItem['owed'] > 0.0) {

				$part = ($eItem['ePayer'] instanceof \selling\Sale) ? 'sale' : 'invoice';

				$owed[$subscription][$part] = SubscriptionLib::getAmountSum($owed[$subscription][$part], $eItem['owed']);
				$payers[$subscription][$part][$eItem['ePayer']['id']] = TRUE;

			}

		}

		foreach($payers as $subscription => $parts) {
			foreach($parts as $part => $ids) {
				$owed[$subscription][$part.'s'] = count($ids);
			}
		}

		foreach($cSubscriptionScheduledUnpaid as $eSubscription) {

			$owed[$eSubscription['id']] ??= self::OWED_NONE;

			$owed[$eSubscription['id']]['scheduled'] = $eSubscription['scheduledUnpaid'];
			$owed[$eSubscription['id']]['payments'] = $eSubscription['cSubscriptionPayment']->count();

		}

		foreach($cSubscription as $eSubscription) {

			if(SubscriptionLib::getPaymentMode($eSubscription)[0] !== Contract::WALLET) {
				$eSubscription['owed'] = $owed[$eSubscription['id']] ?? self::OWED_NONE;
			}

		}

	}

	/**
	 * Les ventes et factures livrées de ces souscriptions qui restent à régler, chacune une fois
	 * (`payer`) avec les souscriptions qu'elle porte (`cSubscription`) et ce que leurs lignes en
	 * doivent encore (`amount`), sur leurs lignes lues par `getOwedHeld()`, comme au bilan : une pièce
	 * réglée en partie y compte pour son reste, et une pièce qui ne doit plus rien n'y est pas.
	 */
	private static function getSalesOwed(\Collection $cSubscription, \Collection $cItemOwed): array {

		$salesOwed = [];

		foreach($cItemOwed as $eItem) {

			if($eItem['ePayer']->empty() or $eItem['owed'] === NULL) {
				continue;
			}

			$payer = $eItem['ePayer']::class.'-'.$eItem['ePayer']['id'];

			$salesOwed[$payer] ??= ['payer' => $eItem['ePayer'], 'cSubscription' => new \Collection(), 'amount' => 0.0];
			$salesOwed[$payer]['cSubscription'][$eItem['subscription']['id']] = $cSubscription[$eItem['subscription']['id']];
			$salesOwed[$payer]['amount'] = SubscriptionLib::getAmountSum($salesOwed[$payer]['amount'], $eItem['owed']);

		}

		return array_values(array_filter($salesOwed, fn(array $saleOwed) => $saleOwed['amount'] > 0.0));

	}

	/**
	 * Ce que doivent encore les lignes livrées de ces souscriptions (`SaleLib::getOwedBySubscriptions()`),
	 * sans celles d'une distribution annulée : le bilan la dit annulée et déduite sous le tableau, et
	 * ni lui ni le panneau d'archivage ne la disent à régler. L'onglet Règlements suit les ventes et non
	 * les dates, et garde ces lignes.
	 */
	private static function getOwedHeld(\Collection $cSubscription): \Collection {

		$cItem = SaleLib::getOwedBySubscriptions($cSubscription);

		if($cItem->empty()) {
			return $cItem;
		}

		$shopDates = [];

		foreach($cItem as $eItem) {
			$shopDates[] = $eItem['sale']['shopDate']['id'];
		}

		$cDistributionCanceled = Distribution::model()
			->select(['id', 'shopDate'])
			->whereShopDate('IN', array_unique($shopDates))
			->whereStatus(Distribution::CANCELED)
			->getCollection(NULL, NULL, 'shopDate');

		return $cItem->find(fn(\selling\Item $eItem) => $cDistributionCanceled->offsetExists($eItem['sale']['shopDate']['id']) === FALSE);

	}

	/**
	 * Les cagnottes qui n'ont pas réglé des distributions déjà livrées de ce contrat, indexées par la
	 * fiche qui porte la cagnotte, chez le producteur, chacune avec la somme de ses lignes du contrat
	 * restées à régler (`unpaid`) et le rattachement que le panneau nomme (`eProducer`). La souscription
	 * se lit réglée par la cagnotte comme au bilan (`getByContract()`) : par la souscription et non par
	 * la fiche, une dérogation en faisant sortir un adhérent.
	 */
	private static function getWalletUnpaid(\Collection $cContract, \Collection $cSubscription, Producer $eProducer): \Collection {

		$cCustomerWallet = WalletLib::getByContracts(WalletLib::findContracts($cContract));

		$cSubscriptionWallet = $cSubscription->find(fn(Subscription $eSubscription) => $cCustomerWallet->find(
			fn(\selling\Customer $eCustomer) => $eCustomer['cSubscription']->offsetExists($eSubscription['id']),
			limit: 1,
			default: new \selling\Customer()
		)->notEmpty());

		$unpaid = SaleLib::getWalletUnpaidBySubscriptions($cSubscriptionWallet);

		$cCustomerUnpaid = new \Collection();

		foreach($cCustomerWallet as $eCustomerWallet) {

			$amount = 0.0;

			foreach($eCustomerWallet['cSubscription'] as $eSubscription) {
				// La cagnotte porte aussi les souscriptions d'autres contrats, que `$unpaid` ne compte pas.
				$amount = round($amount + ($unpaid[$eSubscription['id']] ?? 0.0), 2);
			}

			if($amount <= 0.0) {
				continue;
			}

			// Copiée avant d'y poser la somme : la cagnotte est aussi celle des autres contrats du
			// producteur, dont ce contrat ne dit rien.
			$eCustomer = clone $eCustomerWallet;
			$eCustomer['unpaid'] = $amount;
			$eCustomer['eProducer'] = $eProducer;

			$cCustomerUnpaid[$eCustomer['id']] = $eCustomer;

		}

		return $cCustomerUnpaid;

	}

	/**
	 * Les souscriptions que le bilan compte, comme celui des adhérents (`CsvLib::getExportBalance()`) :
	 * signées, et résiliées quand elles gardent au moins une date.
	 *
	 * Avec `$canceledWithoutDates`, aussi les résiliées qui ne gardent aucune date : le bilan du
	 * producteur les liste, puisque c'est lui qui a reçu leur règlement, et qu'une cagnotte créditée
	 * par l'adhérent reste chez lui après la résiliation (arbitrage T3 de G9-29, remarque 2).
	 */
	private static function getSubscriptions(\Collection $cContract, bool $canceledWithoutDates = FALSE): \Collection {

		if($cContract->empty()) {
			return new \Collection();
		}

		$cSubscription = Subscription::model()
			->select(Subscription::getSelection())
			->whereContract('IN', $cContract)
			->whereStatus('!=', Subscription::DRAFT)
			->or(
				fn() => $this->whereStatus('!=', Subscription::CANCELED),
				fn() => $this->where(new SubscriptionDistributionModel()->whereSubscription(new \Sql('m1.id'))->existsSql()),
				if: $canceledWithoutDates === FALSE
			)
			->getCollection(NULL, NULL, 'id');

		$collator = \L::getCollator(TRUE);

		return $cSubscription->sort(fn(Subscription $e1, Subscription $e2) => (
			$collator->compare($e1['customer']->getName(), $e2['customer']->getName()) ?:
			($e1['id'] <=> $e2['id'])
		));

	}

	/**
	 * Les livraisons du producteur sur la période du contrat qui n'ont pas eu lieu le jour dit : celles
	 * qu'il a reportées, chacune avec la date qui accueille ses paniers (`fillPostponedTo()`), puis
	 * celles que le contrat a perdues (`DistributionHolder::getWithdrawnSql()`), parce qu'il a annulé sa
	 * livraison ou que le collectif a annulé la distribution. Rangées par date. Une date qu'il n'a
	 * jamais acceptée, proposée ou refusée, n'a jamais été la sienne.
	 */
	private static function getChangesByContract(Contract $eContract): array {

		$cDistributionHolder = DistributionHolder::model()
			->select(DistributionHolder::getSelection())
			->join(Distribution::model(), 'm2.id = m1.distribution')
			->join(\shop\Date::model(), 'm3.id = m2.shopDate')
			->where('m1.producer', $eContract['producer'])
			->where('m1.status', 'IN', DistributionHolder::getStatusesDesignated())
			->where('m3.deliveryDate', '>=', $eContract['startAt'])
			->where('m3.deliveryDate', '<=', $eContract['endAt'])
			->where(new \Sql('(m1.status = '.DistributionHolder::model()->format(DistributionHolder::POSTPONED).' OR '.DistributionHolder::getWithdrawnSql('m2', 'm1').')'))
			->where(ContractExclusion::getNotExcludedSql(Contract::model()->format($eContract), 'm1.distribution'))
			->getCollection();

		$cDistributionHolder->sort(fn(DistributionHolder $e1, DistributionHolder $e2) => $e1['distribution']['shopDate']['deliveryDate'] <=> $e2['distribution']['shopDate']['deliveryDate']);

		$cDistributionHolderPostponed = $cDistributionHolder->find(fn(DistributionHolder $eDistributionHolder) => ($eDistributionHolder['status'] === DistributionHolder::POSTPONED));
		$cDistributionHolderWithdrawn = $cDistributionHolder->find(fn(DistributionHolder $eDistributionHolder) => ($eDistributionHolder['status'] !== DistributionHolder::POSTPONED));

		DistributionHolderLib::fillPostponedTo($cDistributionHolderPostponed);

		return [$cDistributionHolderPostponed, $cDistributionHolderWithdrawn];

	}

}
?>
