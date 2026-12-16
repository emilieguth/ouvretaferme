<?php
namespace amap;

/**
 * Le décor des deux fichiers de la souscription : une saison tenue, un contrat ouvert qui la couvre,
 * sa formule, et de quoi engager quelqu'un dessus.
 *
 * Il tient à part parce que `Subscription.t.php` pèse les règles du Lib et `SubscriptionPage.t.php`
 * les portes des quatre routes : ce sont deux questions, et c'est la même scène. Le partage suit
 * celui de `DistributionFixture.t.php`, dont il hérite la transaction annulée à chaque méthode.
 */
class SubscriptionFixtureTest extends DistributionFixtureTest {

	const NAME_AMAP_RACE = 'zzTest AMAP des courses';
	const NAME_PRODUCER_RACE = 'zzTest Ferme des courses';
	const EMAIL_RACE = 'zztest.courses@example.org';

	/** Semés à la demande, par les seules classes qui jouent une course de verrou (`seedRace()`). */
	protected int $raceAmap;
	protected int $raceProducer;
	protected int $raceContract;
	protected int $raceSubscription;

	/** La raison du refus, quand le semis des courses n'a pas pu aller au bout */
	private ?string $raceFailure = NULL;

	/**
	 * Une saison tenue par un producteur, un contrat ouvert qui la couvre entièrement, sa formule, et
	 * le point de retrait du collectif.
	 *
	 * La période du contrat part de la première distribution et s'arrête à la dernière : toutes les
	 * dates entrent donc dans la souscription, et un test qui en retire une la retire lui-même.
	 *
	 * Le prix de la formule se passe quand le test écrit ses montants en nombres du décor.
	 */
	protected function scene(int $weeks = 8, float $privatePrice = 3.5): array {

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);
		$this->writeCharter($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$ePoint = $this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap, $weeks);

		$eProducer = $this->link($this->structureFirst);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product($privatePrice);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog);

		$this->open($eContract);

		// Le décor se monte au nom du propriétaire de l'AMAP et la scène se joue au nom du producteur :
		// c'est lui que `prepareCreate()` interroge par `canManage()` pour ouvrir la liste des adhérents
		// qu'on peut engager, et l'écran « Inscrire » est le sien.
		$this->connect($this->userProducer);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution];

	}

	/**
	 * Le décor des courses de verrou : une AMAP et une ferme à elles, d'un compte fictif, le
	 * rattachement de la ferme, des dates qu'elle tient, un contrat ouvert et le brouillon d'un adhérent.
	 *
	 * Le processus à part d'une course ne voit que des lignes validées, la transaction de la méthode
	 * lui rendant invisible ce qu'elle pose (`assertWaitsForTheLock()`). Le décor se sème donc depuis
	 * `init()`, hors de toute transaction, par les seules classes qui jouent une course, et il vit d'un
	 * lancement à l'autre : chaque pièce se retrouve, celle qui manque se crée.
	 *
	 * Il vit dans deux structures et un compte à lui, que les scènes ne lisent pas : ce qu'il valide
	 * n'entre dans aucune d'elles. Posé dans les structures du semis commun, il entrerait dans chaque
	 * scène qui lit les distributions, les catalogues ou les rattachements de celles-ci, la transaction
	 * d'une méthode ne défaisant que ce qu'elle écrit.
	 *
	 * Un refus se rend par `assertRace()`.
	 */
	protected function seedRace(): void {

		$eUserOnline = \user\ConnectionLib::getOnline();

		try {
			\structure\StructureLib::keepConnection(fn() => $this->seedRaceDecor());
		} catch(\Throwable $e) {
			$this->raceFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserOnline);

	}

	protected function assertRace(): bool {

		if($this->raceFailure !== NULL) {
			$this->assertFail('semis des courses refusé : '.$this->raceFailure);
			return FALSE;
		}

		return TRUE;

	}

	private function seedRaceDecor(): void {

		$eUser = $this->seedUser(self::EMAIL_RACE, 'Courses');

		$eStructureAmap = $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP_RACE, $eUser);
		$eStructureProducer = $this->seedStructure(\structure\Structure::PRODUCER, self::NAME_PRODUCER_RACE, $eUser);

		$this->seedLegal($eStructureProducer);

		// Les courses jouent sur leur AMAP, que le décor ouvre comme pour toute autre méthode
		\structure\StructureLib::connectDatabase($eStructureAmap, migrate: FALSE);

		// Le compte fictif administre les deux structures : c'est lui que `prepareCreate()` interroge par
		// `canManage()` pour ouvrir la liste des adhérents qu'on peut engager.
		$this->connect($eUser['id']);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$ePoint = $this->point($eStructureAmap);

		$this->catalog($eStructureAmap, $eShop, $eStructureProducer);

		$eProducer = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($eStructureAmap)
			->whereProducer($eStructureProducer)
			->get();

		if($eProducer->empty()) {

			$eProducer = new Producer([
				'amap' => $eStructureAmap,
				'producer' => $eStructureProducer,
				'user' => $eUser
			]);

			$this->createProducer($eProducer, $eUser);

			$eProducer = Producer::model()
				->select(Producer::getSelection())
				->whereId($eProducer['id'])
				->get();

		}

		// La course du report lit `deliveryDate >= CURRENT_DATE` en SQL, que `setClock()` ne fige pas :
		// les dates se comptent par la même lecture, et le décor en pose de nouvelles quand il ne lui en
		// reste plus deux, une à reporter et une pour l'accueillir.
		if(DistributionHolderLib::getUpcomingByProducer($eProducer)->count() < 2) {
			$this->seedRaceDates($eStructureAmap, $eShop, $eProducer);
		}

		$cDistributionUpcoming = DistributionHolderLib::getUpcomingByProducer($eProducer);

		$eContract = Contract::model()
			->select('id')
			->whereProducer($eProducer)
			->whereStatus(Contract::OPEN)
			->sort(['id' => SORT_ASC])
			->get();

		if($eContract->empty()) {

			$eContract = $this->contract(
				$eProducer,
				$cDistributionUpcoming->first()['shopDate']['deliveryDate'],
				$cDistributionUpcoming->last()['shopDate']['deliveryDate']
			);

			$eProduct = $this->product(3.5, $eStructureProducer);
			$eCatalog = $this->ownCatalog($eShop, $eStructureProducer);

			$this->offer($eCatalog, $eProduct, $eStructureProducer);
			$this->line($eContract, $eProduct, $eCatalog);

			$this->open($eContract);

		}

		$eContract = ContractLib::getByProducerAndId($eProducer, $eContract['id']);

		$eSubscription = Subscription::model()
			->select('id')
			->whereContract($eContract)
			->whereStatus(Subscription::DRAFT)
			->where(new SubscriptionDistributionModel()->whereSubscription(new \Sql('m1.id'))->existsSql())
			->sort(['id' => SORT_ASC])
			->get();

		if($eSubscription->empty()) {

			$kept = $cDistributionUpcoming
				->find(fn(Distribution $eDistribution) => $eDistribution['shopDate']['deliveryDate'] <= $eContract['endAt'])
				->getIds();

			$eSubscription = $this->subscribe(
				$eStructureAmap,
				$eContract,
				$this->post($eContract, $this->customer($eStructureAmap, 'Course'), ContractProductLib::getByContract($eContract)->first()['product'], $ePoint, $kept)
			);

		}

		$this->raceAmap = $eStructureAmap['id'];
		$this->raceProducer = $eProducer['id'];
		$this->raceContract = $eContract['id'];
		$this->raceSubscription = $eSubscription['id'];

	}

	/**
	 * Trois jeudis tenus par le producteur des courses, le premier dans un mois, puis à six mois et à
	 * un an : le décor dure sept mois avant d'en reposer. La période s'arrête un jour avant l'année,
	 * dans les deux ans que `DateLib::isPeriodValid()` admet.
	 */
	private function seedRaceDates(\structure\Structure $eStructureAmap, \shop\Shop $eShop, Producer $eProducer): void {

		$periodStart = new \DateTimeImmutable(\Clock::date())->modify('+30 days')->format('Y-m-d');
		$periodEnd = new \DateTimeImmutable($periodStart)->modify('+1 year -1 day')->format('Y-m-d');

		$thursdays = $this->thursdaysBetween($periodStart, $periodEnd);

		$fw = new \FailWatch();

		$cDate = $this->prepare($eStructureAmap, $eShop, $periodStart, $periodEnd, [
			$thursdays[0],
			$thursdays[intdiv(count($thursdays), 2)],
			$thursdays[count($thursdays) - 1]
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('dates des courses refusées : '.json_encode($fw->get())));

		// Les seules distributions nées : un jour déjà occupé n'en fait naître aucune, et le producteur
		// garde celles qu'il tenait.
		$cDistribution = DistributionLib::createCollection($eStructureAmap, $cDate);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

	}

	/**
	 * La charte de l'AMAP, rédigée : la signature demande alors ses deux cases, ce que les tests de la
	 * souscription supposent. `CharterTest` éprouve la signature sans charte.
	 */
	protected function writeCharter(\structure\Structure $eStructureAmap): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);

		$fw = new \FailWatch();

		$eConfiguration->build(['charter'], ['charter' => '<p>Chaque adhérent assure au moins deux permanences par saison.</p>']);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('charte refusée : '.json_encode($fw->get())));

		ConfigurationLib::update($eConfiguration, ['charter']);

	}

	/**
	 * Ce que le formulaire de souscription poste, dates comprises, et **rien de plus**.
	 *
	 * Ni les deux cases de l'engagement, qui ont quitté le formulaire avec la signature, ni le nom du
	 * bouton pressé : un formulaire ajax se sérialise par `new FormData(this)` sans submitter
	 * (`framework/util/static/js/lime.js:606-608`), donc aucun `$_POST` du produit ne porte jamais un
	 * nom de bouton. Un test qui en ajoute un exerce un chemin que le navigateur n'emprunte pas.
	 */
	protected function post(Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, array $kept): array {

		return [
			'contract' => $eContract['id'],
			'customer' => $eCustomer['id'],
			'customerSecond' => '',
			'product' => $eProduct['id'],
			'number' => 1,
			'shopPoint' => $ePoint['id'],
			'kept' => $kept
		];

	}

	/**
	 * Le contrat de la scène passé en commande par date, une seconde ligne à un autre prix, et
	 * l'adhérent qui commande.
	 */
	protected function orderByDate(\structure\Structure $eStructureAmap, Contract $eContract): array {

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$eProductSecond = $this->formula($eContract, 5.0);

		// L'adresse sert au test qui invite Élise à re-souscrire, l'invitation partant par e-mail.
		return [$eProductSecond, $this->customer($eStructureAmap, 'Élise', email: 'zzrenew.elise@example.org')];

	}

	/** Ce que la grille poste : ni formule ni quantité à plat, une case par `number[<distribution>_<product>]`. */
	protected function postGrid(Contract $eContract, \selling\Customer $eCustomer, \shop\Point $ePoint, array $number): array {

		return [
			'contract' => $eContract['id'],
			'customer' => $eCustomer['id'],
			'customerSecond' => '',
			'shopPoint' => $ePoint['id'],
			'number' => $number
		];

	}

	/**
	 * La souscription posée par le chemin de la page, sans la page, et ce qu'elle a refusé
	 * (`[nom, message, wrapper]`). Rien n'est écrit au premier refus.
	 *
	 * Le contrat est passé à `prepareCreateCollection()` comme seul souscriptible : la liste que
	 * `getSubscribableByAmap()` en dresse n'est pas ce que les tests de la grille éprouvent.
	 */
	protected function subscribeGrid(\structure\Structure $eStructureAmap, Contract $eContract, array $input): array {

		$eSubscription = SubscriptionLib::getNew($eContract);

		$cContractSubscribable = new \Collection();
		$cContractSubscribable[$eContract['id']] = $eContract;

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreateCollection(new \Collection([$eSubscription]), $eStructureAmap, $cContractSubscribable);
		SubscriptionLib::prepareStart($eSubscription, $this->getCustomerPosted($eSubscription, $input));
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesCreateByContract($eContract), $input);

		$fails = $fw->format();

		if($fails === []) {
			SubscriptionLib::create($eSubscription);
		}

		return [$eSubscription, $fails];

	}

	/** La commande par date signée d'un adhérent, ses cases postées comme la grille les poste. */
	protected function engageGrid(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \shop\Point $ePoint, array $number): Subscription {

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, $number));

		if($fails !== []) {
			throw new \Exception('commande par date refusée : '.json_encode($fails));
		}

		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	/**
	 * La personne engagée que `prepareStart()` compte, lue comme `getCreateElement()` la lit : dans la
	 * liste de ceux que l'acteur peut engager, personne pour un identifiant posté hors d'elle. Un
	 * envoi sans le champ vaut zéro, comme `POST('customer', 'int')` : des tests éprouvent ce refus.
	 */
	protected function getCustomerPosted(Subscription $eSubscription, array $input): \selling\Customer {

		$customer = (int)($input['customer'] ?? 0);

		return $eSubscription['cCustomerSubscriber']->offsetExists($customer) ? $eSubscription['cCustomerSubscriber'][$customer] : new \selling\Customer();

	}

	/**
	 * Ce que le panneau de signature poste. Les deux cases voyagent aussi dans `post()`, le formulaire
	 * de souscription signant au même envoi quand on presse « Signer » : c'est la même chaîne, et
	 * `sign()` lit le même tableau des deux côtés.
	 */
	protected function consent(): array {
		return ['acceptConditions' => '1', 'acceptCharter' => '1'];
	}

	/**
	 * La souscription posée par le chemin de la page, sans la page : les trois préparations du Lib
	 * avant `build()`, dans l'ordre où `getCreateElement()` les appelle.
	 */
	protected function subscribe(\structure\Structure $eStructureAmap, Contract $eContract, array $input): Subscription {

		$eSubscription = SubscriptionLib::getNew($eContract);

		$fw = new \FailWatch();

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);
		SubscriptionLib::prepareStart($eSubscription, $this->getCustomerPosted($eSubscription, $input));
		SubscriptionLib::prepareKept($eSubscription, $input);

		$eSubscription->build(SubscriptionLib::getPropertiesCreate(), $input);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('souscription refusée : '.json_encode($fw->get())));

		SubscriptionLib::create($eSubscription);

		return $eSubscription;

	}

	/** La souscription signée d'un adhérent sur ce contrat, sur les dates que `$kept` désigne ou sur toutes. */
	protected function engage(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, ?array $kept = NULL): Subscription {

		$eSubscription = $this->subscribe(
			$eStructureAmap,
			$eContract,
			$this->post($eContract, $eCustomer, $eProduct, $ePoint, $kept ?? $cDistribution->getIds())
		);

		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	/** Le rattachement du producteur de ce contrat, chargé comme le produit le charge. */
	protected function producer(Contract $eContract): Producer {

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eContract['producer'])
			->get();

	}

	/** Les engagements de ce producteur sur cette date dont la vente reste à faire, comme la tâche de nuit les lit. */
	protected function missing(Producer $eProducer, Distribution $eDistribution): \Collection {

		return SubscriptionDistributionLib::getMissingByProducersAndDistributions(
			new \Collection([$eProducer['id'] => $eProducer]),
			new \Collection([$eDistribution['id'] => $eDistribution]),
			Subscription::getSelection()
		)[$eDistribution['id']] ?? new \Collection();

	}

	/** Tous les engagements de ce producteur sur cette date, vente faite ou non. */
	protected function engaged(Producer $eProducer, Distribution $eDistribution): \Collection {

		return SubscriptionDistributionLib::getEngagedByProducersAndDistributions(
			new \Collection([$eProducer['id'] => $eProducer]),
			new \Collection([$eDistribution['id'] => $eDistribution]),
			Subscription::getSelection()
		)[$eDistribution['id']] ?? new \Collection();

	}

	/**
	 * Le statut de préparation d'une vente, posé par le chemin du produit.
	 *
	 * Deux raisons de passer par le Lib plutôt que d'écrire la colonne. `SaleLib::update()` propage le
	 * statut aux lignes de la vente (`selling/lib/Sale.l.php:1764`), et `sellingItem.status` est
	 * justement la colonne que l'anti-join de `SubscriptionDistributionLib::selectMissing()` lit : une
	 * écriture directe monterait une vente livrée dont les lignes seraient restées confirmées, état
	 * qu'aucun geste du produit ne produit. Et la vente se relit d'abord, `update()` exigeant
	 * `secured` et `closed` sur l'élément, que les sélections d'AMAP ne chargent pas.
	 */
	protected function updatePreparationStatus(\selling\Sale $eSale, string $preparationStatus): void {

		$eSaleRead = \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

		\selling\SaleLib::updatePreparationStatus($eSaleRead, $preparationStatus);

	}

	/**
	 * Le formulaire des deux écrans de souscription, rendu.
	 *
	 * Le minimum et les distributions passées sont posés en argument et non semés : ce sont deux
	 * paramètres de la méthode, et les poser allume le bloc du prorata et les deux queues du
	 * compteur, qu'un contrat qui commence demain sans minimum laisse éteints.
	 *
	 * `$minimum` à NULL rend l'autre écran, celui d'un contrat qui ne demande aucun nombre de
	 * distributions ; le plancher d'une distribution que garde toute souscription suit alors.
	 */
	protected function subscribeForm(\structure\Structure $eStructureAmap, Contract $eContract, bool $forOther, ?int $minimum = 2): string {

		$eSubscription = SubscriptionLib::getNew($eContract);
		$eSubscription['customer'] = $this->customer($eStructureAmap, $forOther ? 'Éliane' : 'Élise');
		$eSubscription['forOther'] = $forOther;

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		// Les dates closes et la date limite de la prochaine date ouverte se lisent comme la page les lit.
		[$cDistributionRemaining] = SubscriptionLib::getDistributionsNew($eSubscription);

		// Les deux formulaires relisent la souscription à leur dernière marche, que la page prépare
		// avant le rendu.
		$this->prepareSubscribeForm($eSubscription, $cDistributionRemaining, $forOther);

		// Les nombres de l'écran sont forcés plus bas, et aucun montant ne leur répondrait.
		$eSubscription['amountShown'] = NULL;
		$eSubscription['paymentsPlanned'] = SubscriptionPaymentLib::getPlanned($eContract, NULL);

		// La grille d'une commande par date naît vide : chaque date à zéro, sans aucune quantité.
		if($eContract['profile'] === Contract::ORDER_BY_DATE) {
			SubscriptionDistributionProductLib::fillGridFigures($eSubscription, $cDistributionRemaining, new \Collection());
		}

		// Le décor livre dans l'avenir : chaque date laisse encore poser une absence.
		$eSubscription['datesCounter'] = SubscriptionLib::getDatesCounter($eContract, $cDistributionRemaining->count(), $cDistributionRemaining->count(), $minimum, $minimum ?? 1, NULL, $forOther, TRUE);

		$eContract['walletOnline'] = ContractLib::acceptWalletOnline($eContract);
		$eContract['cMethodAccepted'] = ContractLib::getPaymentMethods($eContract);

		return new SubscriptionUi()->getSubscribeForm(
			$eContract,
			$eSubscription,
			$cDistributionRemaining,
			$cDistributionRemaining,
			ContractLib::getDistributionsWithdrawnByContract($eContract),
			$minimum,
			$minimum ?? 1,
			NULL,
			// Le total suit la distribution passée que la ligne suivante force : les trois nombres se
			// répondent à l'écran, et un contrat qui compterait autant de dates qu'il en reste après
			// une passée n'existe pas.
			$cDistributionRemaining->count() + 1,
			1,
			$forOther
		);

	}

	/**
	 * Le même formulaire, mais rendu avec la préparation que la route lui pose (`$prepareForm`,
	 * `page/subscription.p.php`) : le minimum et les distributions passées y sont ceux que le Lib
	 * calcule sur le décor.
	 *
	 * `subscribeForm()` les force au contraire, pour allumer des phrases qu'une saison entièrement à
	 * venir laisse éteintes. Les deux se valent pour peser un libellé, mais un nombre posé à la main
	 * ne prouve rien de ce que l'écran compte : ce qu'il annonce, c'est cette chaîne-là.
	 */
	protected function subscribeFormAsPage(\structure\Structure $eStructureAmap, Contract $eContract, bool $forOther): string {

		$eSubscription = SubscriptionLib::getNew($eContract);
		$eSubscription['customer'] = $this->customer($eStructureAmap, $forOther ? 'Éliane' : 'Élise');
		$eSubscription['forOther'] = $forOther;

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		[$cDistributionRemaining, $cDistributionOrderable] = SubscriptionLib::getDistributionsNew($eSubscription);
		$absencesBefore = SubscriptionLib::getAbsencesBefore($eSubscription);
		$cDistributionKept = SubscriptionLib::getKeptDefault($eContract, $cDistributionOrderable, $absencesBefore);
		$distributionsTotal = SubscriptionLib::getDistributionsTotal($eSubscription);
		$minimumKept = SubscriptionLib::getDistributionsKeptMin($eContract, $cDistributionOrderable);

		[$minimum, $maximum] = match($eContract['profile']) {
			Contract::SEASON_BASKET => [
				($eContract['absencesMax'] === NULL) ? NULL : $minimumKept,
				($eContract['absencesMin'] === NULL) ? NULL : SubscriptionLib::getDistributionsKeptMax($eContract, $cDistributionOrderable, $absencesBefore)
			],
			Contract::ORDER_BY_DATE => [SubscriptionLib::getDistributionsMin($eContract, $cDistributionOrderable), NULL]
		};

		$this->prepareSubscribeForm($eSubscription, $cDistributionKept, $forOther);

		// Le décor livre dans l'avenir : chaque date laisse encore poser une absence.
		$eSubscription['datesCounter'] = SubscriptionLib::getDatesCounter($eContract, $cDistributionKept->count(), $cDistributionRemaining->count(), $minimum, $minimumKept, $maximum, $forOther, TRUE);

		$eContract['walletOnline'] = ContractLib::acceptWalletOnline($eContract);
		$eContract['cMethodAccepted'] = ContractLib::getPaymentMethods($eContract);

		return new SubscriptionUi()->getSubscribeForm(
			$eContract,
			$eSubscription,
			$cDistributionRemaining,
			$cDistributionKept,
			ContractLib::getDistributionsWithdrawnByContract($eContract),
			$minimum,
			$minimumKept,
			$maximum,
			$distributionsTotal,
			$distributionsTotal - $cDistributionRemaining->count(),
			$forOther
		);

	}

	/**
	 * Les montants du premier rendu des deux écrans de souscription, avec la préparation que la route
	 * leur pose (`$prepareForm`, `page/subscription.p.php`) : le prix de la distribution, le montant,
	 * le calcul et la somme de la marche « La signature ».
	 */
	protected function subscribeFigures(\structure\Structure $eStructureAmap, Contract $eContract, bool $forOther): Subscription {

		$eSubscription = SubscriptionLib::getNew($eContract);
		$eSubscription['customer'] = $this->customer($eStructureAmap, $forOther ? 'Éliane' : 'Élise');
		$eSubscription['forOther'] = $forOther;

		SubscriptionLib::prepareCreate($eSubscription, $eStructureAmap);

		$cDistributionRemaining = SubscriptionLib::getRemaining($eSubscription);
		$cDistributionKept = SubscriptionLib::getKeptDefault($eContract, $cDistributionRemaining, SubscriptionLib::getAbsencesBefore($eSubscription));

		$this->prepareSubscribeForm($eSubscription, $cDistributionKept, $forOther);

		return $eSubscription;

	}

	/**
	 * La fin de la préparation du formulaire, dans l'ordre de `$prepareForm` (`page/subscription.p.php`) :
	 * le chiffrage du premier rendu, puis la relecture et la somme de la marche « La signature », sans
	 * adhésion à renouveler.
	 */
	protected function prepareSubscribeForm(Subscription $eSubscription, \Collection $cDistributionKept, bool $forOther): void {

		SubscriptionLib::prepareAmountsNew($eSubscription, $cDistributionKept, $forOther);
		SubscriptionLib::prepareReviewKept($eSubscription);
		SubscriptionLib::prepareReviewMembership($eSubscription, NULL);

		$eSubscription['share'] = SubscriptionLib::getEngagementShare($eSubscription);

	}

	/**
	 * La fiche d'une souscription, rendue, avec la préparation que la route `/amap/{id}/souscriptions/
	 * {subscription}` lui pose (`$prepareFigures`, `page/subscription.p.php`).
	 */
	protected function subscriptionRecord(Subscription $eSubscription, bool $forProducer): string {

		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscription);
		SubscriptionDistributionLib::fillWithYear($cSubscriptionDistribution);
		$counts = SubscriptionDistributionLib::countBySubscription($eSubscription);
		SubscriptionLib::fillContractProducts(new \Collection([$eSubscription]));

		SubscriptionDistributionLib::fillInContract($eSubscription, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscription, $eSubscription['keptInContract'], $eSubscription['absentInContract']);
		if($eSubscription['status'] === Subscription::DRAFT) {
			$eSubscription['keptSigned'] = SubscriptionLib::countKeptSigned($eSubscription, $cSubscriptionDistribution);
			$eSubscription['signClosed'] = $eSubscription->getSignClosed();
		}
		SubscriptionDistributionLib::fillWithdrawn($eSubscription, $cSubscriptionDistribution);
		SubscriptionDistributionLib::fillWithdrawnReplaced($eSubscription);
		SubscriptionDistributionLib::fillWithdrawnNamed($eSubscription);
		$absencesAllowed = SubscriptionLib::getAbsencesAllowed($eSubscription['contract'], $eSubscription['absencesSigned'], $counts[SubscriptionDistribution::KEPT] + $counts[SubscriptionDistribution::ABSENT] + $counts[SubscriptionDistribution::DEDUCTED]);

		$eSubscription['absencesLeft'] = SubscriptionLib::getAbsencesLeft($eSubscription, $counts);
		SubscriptionDistributionLib::fillGestures($eSubscription, $cSubscriptionDistribution);
		$eSubscription['cSubscriptionDistributionMember'] = SubscriptionDistributionLib::getForMember($eSubscription, $cSubscriptionDistribution);

		if($eSubscription['contract']['profile'] === Contract::ORDER_BY_DATE) {
			SubscriptionDistributionProductLib::prepareOrder($eSubscription, $cSubscriptionDistribution);
		}

		[$eSubscription['paymentModeEffective'], $eSubscription['invoicingEffective']] = SubscriptionLib::getPaymentMode($eSubscription);

		$cSubscriptionPayment = SubscriptionPaymentLib::getBySubscription($eSubscription);
		SubscriptionPaymentLib::fillAmountsBefore($eSubscription, $cSubscriptionPayment);
		$cSubscriptionPayment = SubscriptionPaymentLib::findDue($cSubscriptionPayment);

		$eSubscription['scheduled'] = SubscriptionPaymentLib::isScheduled($eSubscription);
		$eSubscription['listed'] = SubscriptionPaymentLib::isListed($eSubscription);
		$eSubscription['secondHousehold'] = SubscriptionInvitationLib::isHousehold($eSubscription);
		// La fiche lue par son titulaire, quel que soit le compte du décor, qui n'est souvent pas le sien :
		// la voix du second adhérent s'éprouve sur le panneau de signature (`Subscription.t.php`).
		$eSubscription['forOther'] = FALSE;
		$eSubscription['eCustomerPartner'] = $eSubscription['customerSecond'];
		$eSubscription['eSubscriptionRequestChange'] = ($eSubscription['status'] === Subscription::DRAFT)
			? SubscriptionRequestLib::getAcceptedForSignature($eSubscription)
			: new SubscriptionRequest();
		SubscriptionLib::fillPlacesForSign($eSubscription['contract'], new \Collection([$eSubscription]));
		$eSubscription['contract']['cMethodAccepted'] = ContractLib::getPaymentMethods($eSubscription['contract']);
		$eSubscription['contract']['walletOnline'] = ContractLib::acceptWalletOnline($eSubscription['contract']);
		$eSubscription['eCustomerWallet'] = WalletLib::getBySubscription($eSubscription, new \selling\Customer());
		$eSubscription['eCustomerSchedule'] = WalletLib::getScheduleBySubscription($eSubscription, new \selling\Customer());

		return new SubscriptionUi()->get(
			$eSubscription,
			$cSubscriptionDistribution,
			$counts,
			SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscription, $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract'])),
			$absencesAllowed,
			$cSubscriptionPayment,
			$forProducer,
			// La page du producteur passe toujours son côté, celle de l'adhérent jamais.
			$forProducer ? Contract::PRODUCER : NULL
		);

	}

	/**
	 * L'en-tête de la fiche de l'adhérent sur cette souscription, pour le compte connecté, avec les
	 * deux demandes que la route `/amap/{id}/souscriptions/{subscription}` prépare pour sa roue : le
	 * changement de formule et l'arrêt.
	 */
	protected function memberHeader(\structure\Structure $eStructureAmap, Subscription $eSubscription, bool $sign = TRUE): string {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		[$eSubscriptionRequest, $eSubscriptionRequestStop] = $this->memberRequests($eSubscriptionRead);

		// Les places que la signature prendrait, comme `$prepareFigures` les pose pour la même route.
		SubscriptionLib::fillPlacesForSign($eSubscription['contract'], new \Collection([$eSubscription]));

		return new SubscriptionUi()->getSubscriptionHeader(
			$eStructureAmap,
			$eSubscription,
			$eSubscriptionRequest,
			$eSubscriptionRequestStop,
			$sign
		);

	}

	/**
	 * Le changement de formule puis l'arrêt que la route de la fiche pose pour sa roue et son bloc des
	 * demandes, sur une seule préparation de la souscription.
	 */
	protected function memberRequests(Subscription $eSubscriptionRead): array {

		$eSubscriptionRequestChange = SubscriptionRequestLib::getNewChange($eSubscriptionRead);

		return [
			($eSubscriptionRead['contract']['profile'] === Contract::SEASON_BASKET) ? $eSubscriptionRequestChange : new SubscriptionRequest(),
			SubscriptionRequestLib::getNewStopByChange($eSubscriptionRequestChange)
		];

	}

	/** L'en-tête de la fiche de l'adhérent connecté, préparé par sa route et rendu comme sa vue le rend. */
	protected function memberPageHeader(Subscription $eSubscription): string {

		$data = $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id']);

		return new SubscriptionUi()->getSubscriptionHeader($data->eStructure, $data->eSubscription, $data->eSubscriptionRequest, $data->eSubscriptionRequestStop, sign: $data->renewal === FALSE);

	}

	/**
	 * Si la fiche de l'adhérent connecté lui offre d'inviter un second adhérent : l'invitation que sa
	 * route prépare, que la fiche signée porte à côté d'elle (`SubscriptionUi::getMemberRecord()`).
	 */
	protected function memberInviteOffered(Subscription $eSubscription): bool {

		$eStructureAmap = SubscriptionLib::getById($eSubscription['id'])['contract']['producer']['amap'];

		$data = $this->viewData('amap/'.$eStructureAmap['id'].'/souscriptions/'.$eSubscription['id'], ['id' => $eStructureAmap['id'], 'subscription' => $eSubscription['id']]);

		return $data->eSubscriptionInvitation->assertCreate();

	}

	/** Le bloc des demandes de la fiche de l'adhérent, préparé comme la route le prépare. */
	protected function memberRequest(Subscription $eSubscription): string {

		return new SubscriptionRequestUi()->getMember(...$this->memberRequests(SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection())));

	}

	/** La liste de contrats de l'adhérent, rendue comme la vue la rend, préparée comme la route la prépare. */
	/**
	 * La fiche de l'adhérent connecté, préparée par sa route et rendue comme sa vue la rend : le bloc
	 * des demandes puis le corps.
	 */
	protected function memberPage(Subscription $eSubscription): string {

		$data = $this->viewData('amap/'.$this->amap.'/souscriptions/'.$eSubscription['id'], ['id' => $this->amap, 'subscription' => $eSubscription['id']]);

		return
			new SubscriptionRequestUi()->getMember($data->eSubscriptionRequest, $data->eSubscriptionRequestStop).
			new SubscriptionUi()->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer, eSubscriptionInvitation: $data->eSubscriptionInvitation);

	}

	/**
	 * La fiche que le producteur connecté ouvre sur la souscription, préparée par sa route et rendue
	 * comme sa vue la rend : la demande qui attend, l'arrêt sans effet, la souscription qui la
	 * remplace, puis le corps.
	 */
	protected function producerPage(Subscription $eSubscription): string {

		$eSubscription->expects(['contract' => ['producer']]);

		$data = $this->viewData(
			'ferme/'.$this->structureFirst.'/amap/'.$eSubscription['contract']['producer']['id'].'/souscriptions/'.$eSubscription['id'],
			['id' => $this->structureFirst, 'amap' => $eSubscription['contract']['producer']['id'], 'subscription' => $eSubscription['id']]
		);

		$h = new SubscriptionRequestUi()->getProducer($data->cSubscriptionRequest);

		if($data->eSubscription['eSubscriptionRequestStopIdle']->notEmpty()) {
			$h .= SubscriptionRequestUi::getStopIdle($data->eSubscription['eSubscriptionRequestStopIdle']);
		}

		if($data->eSubscriptionRequestReplaced->notEmpty()) {
			$h .= new SubscriptionRequestUi()->getReplaced($data->eSubscriptionRequestReplaced, SubscriptionUi::url($data->eStructure, $data->eSubscriptionRequestReplaced['subscriptionNew']));
		}

		return $h.new SubscriptionUi()->get($data->eSubscription, $data->cSubscriptionDistribution, $data->counts, $data->countsInContractByDeliveryDate, $data->absencesAllowed, $data->cSubscriptionPayment, $data->forProducer);

	}

	protected function contractCards(\structure\Structure $eStructureAmap, \selling\Customer $eCustomer): string {

		$cSubscription = SubscriptionLib::getByAmapAndCustomer($eStructureAmap, $eCustomer);

		SubscriptionDistributionLib::fillSubscriptions($cSubscription);
		SubscriptionDistributionLib::fillSubscriptionsNextDistribution($cSubscription);
		SubscriptionDistributionLib::fillSubscriptionsKeptPeriod($cSubscription);

		SubscriptionLib::fillAbsencesAllowed($cSubscription);
		SubscriptionLib::fillContractProducts($cSubscription);
		SubscriptionRequestLib::fillCancelWaitingBySubscriptions($cSubscription);

		$cSubscriptionOver = $cSubscription->find(fn(Subscription $eSubscription) => $eSubscription['status'] === Subscription::CANCELED);

		$cSubscriptionRunning = $cSubscription->find(fn(Subscription $eSubscription) => in_array($eSubscription['status'], [Subscription::DRAFT, Subscription::SIGNED], TRUE));

		$uiSubscription = new SubscriptionUi();

		return $uiSubscription->getContractsRunning(
			$eStructureAmap,
			$cSubscriptionRunning,
			new \Collection(),
			SubscriptionLib::countContractsRunning($cSubscriptionRunning, new \Collection())
		).$uiSubscription->getContractsOver($eStructureAmap, $cSubscriptionOver);

	}

	/** Les jetons `kept[]` du balisage passé, dans l'ordre, avec leur date et leur état. */
	protected function dateTokens(string $html): array {

		preg_match_all('/<input([^>]*name="kept\[\]"[^>]*)>/', $html, $matches);

		$tokens = [];

		foreach($matches[1] as $attributes) {

			preg_match('/value="(\d+)"/', $attributes, $value);

			$tokens[(int)$value[1]] = [
				'checked' => str_contains($attributes, 'checked='),
				'disabled' => str_contains($attributes, 'disabled=')
			];

		}

		return $tokens;

	}

	/** Un adhérent du collectif, éventuellement relié à un compte. */
	/**
	 * `$email` pose l'adresse de la fiche, que l'invitation à re-souscrire exige. La chaîne vide est la
	 * fiche sans adresse, celle que le formulaire enregistre quand le champ reste vide.
	 */
	protected function customer(\structure\Structure $eStructure, string $firstName, \user\User $eUser = new \user\User(), string $email = ''): \selling\Customer {
		return $this->inStructure($eStructure, fn() => $this->writeCustomer($eStructure, $firstName, $eUser, $email));
	}

	private function writeCustomer(\structure\Structure $eStructure, string $firstName, \user\User $eUser, string $email): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest G2',
			'email' => $email,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhérent '.$firstName.' refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		// Le compte se relie après coup : `createFromUser()` recopie l'adresse de livraison du compte,
		// et les comptes fictifs du décor n'en portent aucune.
		if($eUser->exists()) {
			$eCustomer['user'] = $eUser;
			\selling\CustomerLib::update($eCustomer, ['user']);
		}

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	/**
	 * La structure du producteur de cette souscription. Elle porte la fiche de l'adhérent chez lui
	 * (`customerProducer`) et sa cagnotte, que le décor lit et écrit sous elle. Le rattachement se lit sous
	 * l'AMAP, dont il est une ligne.
	 */
	protected function structureProducerOf(Subscription $eSubscription): \structure\Structure {

		return Subscription::model()
			->select(['contract' => ['producer' => ['producer']]])
			->whereId($eSubscription)
			->get()['contract']['producer']['producer'];

	}

	/** Un rattachement actif de la structure passée, sur l'AMAP du décor. */
	protected function link(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/** Le calendrier du producteur aligné sur les dates passées, parmi les désignables. */
	protected function hold(Producer $eProducer, \Collection $cDistributionDesignable, Distribution ...$distributionsHeld): void {

		$cDistribution = new \Collection();

		foreach($distributionsHeld as $eDistribution) {
			$cDistribution[$eDistribution['id']] = $eDistribution;
		}

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionDesignable, $cDistribution);

	}

	/** Un contrat brouillon, relu avec la sélection que les portes et les Lib attendent. */
	protected function contract(Producer $eProducer, string $startAt, string $endAt): Contract {

		// Un contrat ne s'ouvre que chez qui tient une date : le producteur qui n'en tient encore aucune
		// en reçoit une, loin de la période passée (`holdDate()`).
		if(DistributionHolderLib::countUpcomingByProducer($eProducer) === 0) {
			$this->holdDate($eProducer);
		}

		// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`), lu sur les dates
		// que la scène vient de donner au producteur, et posé sur une copie : le rattachement de
		// l'appelant ne garde pas un compte que ses dates peuvent démentir ensuite.
		$eProducer = clone $eProducer;
		$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

		$eContract = ContractLib::getNew($eProducer);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest contrat '.uniqid(),
			'profile' => Contract::SEASON_BASKET,
			'startAt' => $startAt,
			'endAt' => $endAt,
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('contrat refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		// Le moyen que le producteur coche à la marche Règlement, et sans lequel un contrat réglé à
		// chaque distribution ne se publie pas (`Contract::getPublishRefusals()`). Les espèces, qui
		// n'ouvrent aucun autre réglage, à la différence du chèque (ordre) et du virement (IBAN).
		$this->tune($eContract, ['paymentMethods' => [$this->inStructure($eProducer['producer'], fn() => \payment\MethodLib::getByFqn($eProducer['producer'], \payment\MethodLib::CASH))['id']]]);

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	/**
	 * Un brouillon sans période, comme le produit en écrivait avant le 2026-11-20 : un contrat ne
	 * s'ouvre plus que sur des dates tenues, et ce brouillon reste à servir. Il s'ouvre sur la saison
	 * tenue en entier, puis ses bornes s'effacent sans `build()`, qui refuse une période vide à un
	 * contrat neuf (`Contract::startAt.held`), et les dates se rendent : le producteur n'en tient
	 * plus aucune.
	 */
	protected function draftWithoutPeriod(Producer $eProducer, \Collection $cDistribution): Contract {

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->tune($eContract, ['startAt' => NULL, 'endAt' => NULL, 'subscriptionEndAt' => NULL]);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, new \Collection());

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

	/** Un second contrat du même producteur, ouvert sur la même saison et la même formule. */
	protected function contractOther(\structure\Structure $eStructureAmap, Contract $eContract, \Collection $cDistribution, \product\Product $eProduct): Contract {

		$eContractOther = $this->contract(
			$this->producer($eContract),
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->line($eContractOther, $eProduct, $this->ownCatalog($this->shop($eStructureAmap)));
		$this->open($eContractOther);

		return $eContractOther;

	}

	/**
	 * Le moyen auquel le producteur note une échéance réglée : les espèces, le moyen que `contract()`
	 * pose sur chaque contrat du décor.
	 */
	protected function methodCash(): int {
		return \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CASH)['id'];
	}

	/** Les réglages qu'aucune création ne poste, écrits sur la ligne du contrat et relus sur l'élément. */
	protected function tune(Contract $eContract, array $values): void {

		foreach($values as $property => $value) {
			$eContract[$property] = $value;
		}

		Contract::model()->select(array_keys($values))->update($eContract);

	}

	/**
	 * Une ligne de contrat sur le couple produit et catalogue. Une commande par date passe `NULL`
	 * pour la quantité, qu'elle ne retient pas au contrat.
	 */
	protected function line(Contract $eContract, \product\Product $eProduct, \catalog\Catalog $eCatalog, ?float $number = 1.0): ContractProduct {

		$eContractProduct = new ContractProduct([
			'contract' => $eContract,
			'product' => $eProduct,
			'catalog' => $eCatalog,
			'number' => $number
		]);

		ContractProductLib::create($eContractProduct);

		return $eContractProduct;

	}

	/**
	 * L'offre qui rend le couple produit et catalogue vendable, et qui porte donc le prix figé. Elle est
	 * de la structure productrice du décor, ou de celle passée pour un second producteur.
	 */
	protected function offer(\catalog\Catalog $eCatalog, \product\Product $eProduct, \structure\Structure $eStructure = new \structure\Structure()): \catalog\Offer {

		// L'élément se construit à la main pour la même raison que le produit : `getPropertiesCreate()`
		// rend une closure qui dépend du contenant, et ce décor n'éprouve rien de l'offre.
		if($eStructure->empty()) {
			$eStructure = $this->getStructure($this->structureFirst);
		}

		$eOffer = new \catalog\Offer([
			'structure' => $eStructure,
			'type' => \catalog\Offer::PRIVATE,
			'shop' => new \shop\Shop(),
			'date' => new \shop\Date(),
			'catalog' => $eCatalog,
			'product' => $eProduct,
			'variantOf' => new \catalog\Offer(),
			'packaging' => NULL,
			'promotion' => \catalog\Offer::NONE,
			'priceSource' => \catalog\Offer::PRODUCT,
			'price' => $eProduct['privatePrice'],
			'priceInitial' => NULL,
			'priceSteps' => [],
			'status' => \catalog\Offer::ACTIVE
		]);

		$this->inStructure($eStructure, fn() => \catalog\OfferLib::create($eOffer));

		return $eOffer;

	}

	/**
	 * Un catalogue de la structure productrice, ou de celle passée pour un second producteur, sans rayon
	 * ni date : c'est la publication qui l'ouvre.
	 */
	protected function ownCatalog(\shop\Shop $eShop, \structure\Structure $eStructure = new \structure\Structure()): \catalog\Catalog {

		if($eStructure->empty()) {
			$eStructure = $this->getStructure($this->structureFirst);
		}

		$eCatalog = new \catalog\Catalog(['structure' => $eStructure]);

		$fw = new \FailWatch();

		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), [
			'name' => 'zzTest contrat '.uniqid(),
			'type' => $eShop['type'],
			'availability' => \catalog\Catalog::CUSTOM
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('catalogue refusé : '.json_encode($fw->get())));

		$this->inStructure($eStructure, fn() => \catalog\CatalogLib::create($eCatalog));

		return $eCatalog;

	}

	/**
	 * Une seconde formule sur le contrat, à un autre prix, dans le catalogue que la première emploie.
	 *
	 * Le catalogue se relit sur la ligne existante plutôt que d'en ouvrir un second : `applyPrices()`
	 * résout le prix par le couple produit et catalogue, et deux catalogues ouverts portant le même
	 * produit sont exactement l'ambiguïté que la colonne évite.
	 */
	protected function formula(Contract $eContract, float $price): \product\Product {

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$eProduct = $this->product($price);

		$this->offer($eCatalog, $eProduct);
		$this->line($eContract, $eProduct, $eCatalog);

		return $eProduct;

	}

	/**
	 * Une ligne de contrat sans prix : sur le catalogue du contrat mais sans offre, elle retombe sur le
	 * tarif privé du produit (`ContractProductLib::applyPrices()`), qui est vide.
	 */
	protected function unpriced(Contract $eContract): \product\Product {

		$eCatalog = ContractProductLib::getByContract($eContract)->first()['catalog'];

		$eProduct = $this->product(NULL);

		$this->line($eContract, $eProduct, $eCatalog);

		return $eProduct;

	}

	/**
	 * Un produit de la structure productrice du décor, ou de celle passée pour un second producteur.
	 *
	 * Le prix se passe parce que l'offre le recopie : deux formules au même prix ne distinguent pas un
	 * prix qui suit la formule d'un prix resté sur l'ancienne.
	 */
	protected function product(?float $privatePrice = 3.5, \structure\Structure $eStructure = new \structure\Structure()): \product\Product {

		// L'élément se construit à la main et non par `build()` : `ProductLib::getPropertiesCreate()`
		// rend une closure qui dépend du profil, et ce décor n'éprouve rien du produit.
		if($eStructure->empty()) {
			$eStructure = $this->getStructure($this->structureFirst);
		}

		$eProduct = new \product\Product([
			'structure' => $eStructure,
			'status' => \product\Product::ACTIVE,
			'profile' => \product\Product::FOOD,
			'distribution' => \product\Product::PRODUCTION,
			'name' => 'zzTest produit '.uniqid(),
			'unit' => NULL,
			'plant' => NULL,
			'variety' => NULL,
			// `vat` est l'indice du taux dans `ProductSetting::getVatRates()`, pas le taux : 2 vaut
			// 5,5 % en France. Un pourcentage écrit ici tombe dans une colonne `int16` et rend un
			// indice qui n'existe dans aucun pays.
			'vat' => 2,
			'organic' => \product\Product::NO,
			'qualities' => new \Set(),
			'duplicateOf' => new \product\Product(),
			'private' => TRUE,
			'privatePrice' => $privatePrice,
			'pro' => FALSE,
			'proPrice' => NULL
		]);

		$this->inStructure($eStructure, fn() => \product\ProductLib::create($eProduct));

		return $eProduct;

	}

	/**
	 * Le produit passé au kilo. Sans unité, un produit se vend à la pièce, et ses parts se souscrivent
	 * entières (`Subscription::number`, étape `integer`) : un décor qui éprouve des parts décimales
	 * les pose sur un produit au poids.
	 */
	protected function weigh(\product\Product $eProduct): void {

		$eStructure = $this->getStructure($this->structureFirst);

		$this->inStructure($eStructure, function() use($eStructure, $eProduct) {

			$eProduct['unit'] = \product\UnitLib::getOneByStructure($eStructure, 'kg');

			\product\Product::model()->select(['unit'])->update($eProduct);

		});

	}

	/** L'ouverture d'un contrat sans passer par `publish()`, qui poserait aussi les rayons. */
	protected function open(Contract $eContract): void {

		$eContract['status'] = Contract::OPEN;

		Contract::model()->select(['status'])->update($eContract);

	}

	/**
	 * Une distribution reculée dans le passé, écrite sur la date de boutique qui la porte.
	 *
	 * L'écriture est directe comme celle de `tune()` : aucun écran ne recule une distribution déjà
	 * tenue, et ce que le décor pose ici n'est pas un geste du produit mais le temps qui passe.
	 */
	protected function backdate(Distribution $eDistribution, int $days): void {

		$eDate = $eDistribution['shopDate'];
		$eDate['deliveryDate'] = $this->day(-$days);

		\shop\Date::model()->select(['deliveryDate'])->update($eDate);

	}

	protected function movePeriod(Contract $eContract, string $startAt, string $endAt): void {

		$eContract['startAt'] = $startAt;
		$eContract['endAt'] = $endAt;

		Contract::model()->select(['startAt', 'endAt'])->update($eContract);

	}

	/**
	 * La date avec les points de retrait que `Contract::getDeadline()` lit pour borner les commandes
	 * au début de la distribution, posés comme les lecteurs du produit les posent.
	 */
	protected function slotted(Distribution $eDistribution): Distribution {

		SubscriptionDistributionLib::fillSlotPoints(new \Collection([$eDistribution]));

		return $eDistribution;

	}

	/** La distribution à ce rang : la collection est indexée par identifiant, pas par position. */
	protected function nth(\Collection $cDistribution, int $position): Distribution {

		$rank = 0;

		foreach($cDistribution as $eDistribution) {

			if($rank === $position) {
				return $eDistribution;
			}

			$rank++;

		}

		return new Distribution();

	}

	protected function day(int $days): string {
		return new \DateTimeImmutable(\Clock::date())->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
	}

	protected function getDeliveryDate(Distribution $eDistribution): string {

		return \shop\Date::model()
			->select('deliveryDate')
			->whereId($eDistribution['shopDate'])
			->get()['deliveryDate'];

	}

	protected function viewData(string $path, array $get = []): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->viewAction($path, $get));
	}

	/**
	 * `renderView()` de la fixture, sur l'action de `viewAction()` : le corps de la vue rendu sur ce que
	 * sa page a préparé, sans le gabarit.
	 */
	protected function renderAdherentView(string $path, string $request, string $name): string {

		$action = $this->viewAction($path);
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$view = $this->getView($request, $name);
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		ob_start();
		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return ob_get_clean();

	}

	/** Ce que la route d'un geste du formulaire de souscription passe à sa vue, refus compris (`fw`). */
	protected function plannedData(array $input, string $route = 'planned'): \stdClass {

		$action = $this->executePageAction('amap/subscription:'.$route, $input);

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('le geste ne rend pas sa vue ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Les instructions de la réponse à un geste, `[cible, méthode, html]`, celles du client mises à part. */
	protected function renderPlanned(array $input, string $route = 'planned'): array {

		$view = $this->getView('amap/subscription', $route);
		$template = new \AjaxTemplate();
		$template->setData($this->plannedData($input, $route));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$instructions = array_filter($template->formatInstructions(), fn(array $instruction) => $instruction[0] !== 'js');

		return array_values(array_map(fn(array $instruction) => [$instruction[1], $instruction[2][0][0], $instruction[2][0][1][0] ?? NULL], $instructions));

	}

	/**
	 * `executePageAction()` sans son `$data` vide : les écrans de l'adhérent lisent `eUserOnline`, que
	 * seule la route HTTP pose avant la page. Les paramètres de l'adresse se passent à part, le chemin
	 * étant résolu tel quel.
	 */
	protected function viewAction(string $path, array $get = []): \ViewAction {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$get, $get];

		$data = new \stdClass();
		$data->eUserOnline = \user\ConnectionLib::getOnline();

		$action = NULL;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
		} catch(\Action $caught) {
			$action = $caught;
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('l\'écran '.$path.' ne s\'ouvre pas à l\'adhérent ('.($action === NULL ? 'aucune action' : get_class($action)).')');
		}

		return $action;

	}

	/**
	 * Le HTML que Puppeteer lirait : la route distante, appelée sur l'adresse que `PdfLib::build()`
	 * signe, puis le corps de sa vue sur ce qu'elle a préparé. `verifyRemote()` lit le chemin dans
	 * `REQUEST_URI` et la signature dans `$_GET`, que la requête simulée pose tous les deux.
	 * La vue n'est pas chargée : celle des souscriptions et celle des contrats déclarent toutes deux
	 * `updateProduct`, et le second chargement lève dans le même processus (cf. `ContractPage`).
	 */
	protected function engagement(Subscription $eSubscription): string {

		$url = \Lime::signRemote('selling', '/amap/subscription:getEngagement?id='.$eSubscription['id']);

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestUri = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		try {
			$action = $this->executePageAction('amap/subscription:getEngagement', $get, 'GET');
		} finally {
			$_SERVER['REQUEST_URI'] = $requestUri;
		}

		if(($action instanceof \ViewAction) === FALSE) {
			throw new \Exception('la route distante ne rend pas de vue : '.($action === NULL ? 'aucune action' : get_class($action)));
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new PdfUi()->getEngagement($data->e, $data->cSubscriptionDistribution, $data->cSubscriptionPayment, $data->date);

	}

	/**
	 * Ce que la route distante `amap/sheet:getPdf` prépare pour la feuille de distribution imprimée :
	 * celle du bureau de l'AMAP, ou celle d'un producteur quand il est donné. Le document ne se rend que
	 * sur cette donnée, la route y posant ce que les routes d'écran ne posent pas.
	 */
	protected function pdfData(\structure\Structure $eStructureAmap, Distribution $eDistribution, Producer $eProducer = new Producer(), ?int $producerSelectedId = NULL, bool $signing = FALSE): \stdClass {

		$action = $this->pdfAction($eStructureAmap, $eDistribution, $eProducer, $producerSelectedId, $signing);

		$this->assertTrue($action instanceof \ViewAction, 'la route distante ne rend pas le document');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * La route distante, appelée sur l'adresse que `PdfLib::build()` signe. `$producerSelectedId` y borne
	 * la feuille du bureau à un producteur, et `$signing` demande la feuille d'émargement, comme la route
	 * `pdf` les pose sur l'adresse.
	 */
	protected function pdfAction(\structure\Structure $eStructureAmap, Distribution $eDistribution, Producer $eProducer = new Producer(), ?int $producerSelectedId = NULL, bool $signing = FALSE): ?\Action {

		$this->connect(self::USER);

		$url = \Lime::signRemote('selling', ($eProducer->empty()
			? '/amap/sheet:getPdf?id='.$eStructureAmap['id'].'&distribution='.$eDistribution['id']
			: '/amap/sheet:getPdf?id='.$eProducer['producer']['id'].'&distribution='.$eDistribution['id'].'&producer='.$eProducer['id']
		).($producerSelectedId === NULL ? '' : '&producerSelected='.$producerSelectedId).($signing ? '&signing=1' : ''));

		$get = [];
		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestUri = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		try {
			return $this->executePageAction('amap/sheet:getPdf', $get, 'GET');
		} finally {
			$_SERVER['REQUEST_URI'] = $requestUri;
		}

	}

}
?>
