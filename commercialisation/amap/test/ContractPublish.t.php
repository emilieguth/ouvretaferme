<?php
namespace amap;

/**
 * La publication d'un contrat par le collectif (lot G5, morceau 4) : le bureau et le référent
 * désigné publient le brouillon qu'ils ont préparé, le producteur publie tout brouillon de sa
 * structure, et le contrat garde qui l'a publié et quand.
 *
 * Ce qui s'y prouve, sur les cinq personnes de `ContractAmapSide.t.php` : le producteur, le bureau,
 * le référent que ce producteur a désigné, le référent d'un autre producteur, et un adhérent sans rôle.
 * 1. un brouillon que le collectif a préparé se publie par le producteur, le bureau et le référent
 *    désigné ; le référent voisin et l'adhérent butent sur `canPublish` ;
 * 2. un brouillon que le producteur a préparé ne se publie que par lui ;
 * 3. qui passe la porte bute encore sur un brouillon sans produit, et sur un contrat déjà ouvert ;
 * 4. `publishedAt` et `publishedBy` portent l'heure du geste et le compte connecté, et une copie
 *    n'en hérite pas ;
 * 5. le producteur est prévenu quand le collectif publie, et seulement alors ;
 * 6. l'e-mail nomme le collectif, le contrat, celui qui publie, et mène à la fiche côté producteur ;
 * 7. le contrat porte qui l'a préparé et qui l'a publié, avec leurs dates, et n'en porte rien quand il ne le sait pas ;
 * 8. l'en-tête porte « Publier » pour le bureau et le référent désigné, et le bloc Souscriptions ne le
 *    propose pas au bureau sur un brouillon de la ferme ;
 * 9. un brouillon « commande par date » se publie par les mêmes portes que le panier de saison, et la
 *    tête de la fiche comme la dernière marche du tunnel y portent « Publier ».
 * 10. chaque refus de `Contract::getPublishRefusals()` lève son fail et laisse le brouillon fermé :
 *    pas de période, une période où le producteur ne livre rien, aucun moyen de règlement quand
 *    l'adhérent règle chaque distribution ou une facture ; la cagnotte et le règlement hors de
 *    Ouvretaferme se publient sans moyen. Chaque refus a son message, et ni la tête de la fiche ni la
 *    dernière marche ne portent alors « Publier ». Le refus « aucune distribution » mène le bureau à
 *    la fiche du producteur, où il choisit ses dates, et n'y mène pas le producteur.
 * 11. un panier de saison à formule négative, et une commande par date dont toutes les lignes sont
 *    négatives, ne se publient pas ; le refus nomme la formule, et la marche 3 comme l'onglet
 *    Produits se rendent ; une commande par date qui garde une ligne positive se
 *    publie.
 * 12. la dernière marche nomme les catalogues que la publication fait entrer dans la boutique de
 *    l'AMAP, ceux que `ContractLib::getShopCatalogs()` rend à la publication : un par catalogue des
 *    lignes, aucun pour une ligne au prix de base, aucun quand l'AMAP n'a pas de boutique.
 *
 * L'envoi se lit sur le compte que rend `ContractLib::publish()`, jamais sur `mailEmail` : en dev,
 * `SendLib::send()` n'écrit aucune ligne pour une adresse hors de `MailSetting::$devSendOnly`, et l'y
 * ajouter ferait partir un vrai courriel. Même choix que `VolunteerWithdrawalTest`.
 *
 * Les portes passent par `executePage()` et non par la seule méthode, pour éprouver la paire que la
 * route valide. Les méthodes de décor des personnes sont réécrites ici comme dans
 * `ContractAmapSide.t.php`, où elles sont privées.
 *
 * Lancement : dev/test package=amap file=ContractPublish
 */
class ContractPublishTest extends SubscriptionFixtureTest {

	const PRODUCER = 'producteur';
	const BUREAU = 'bureau';
	const REFERENT = 'référent désigné';
	const REFERENT_OTHER = 'référent d\'un autre producteur';
	const ADHERENT = 'adhérent';

	public function testTheCollectivePublishesWhatItPrepared(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		foreach([self::PRODUCER, self::BUREAU, self::REFERENT] as $actor) {

			$eContract = $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct);

			$this->assertEquals(Contract::AMAP, $eContract['source'], 'le brouillon du bureau est de source AMAP');

			$this->connect($actors[$actor]);

			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le '.$actor.' publie le brouillon du collectif');
			$this->assertEquals(Contract::OPEN, $this->reload($eProducer, $eContract)['status'], 'le brouillon publié par le '.$actor.' est ouvert');

		}

		$eContract = $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct);

		foreach([self::REFERENT_OTHER, self::ADHERENT] as $actor) {

			$this->connect($actors[$actor]);

			$this->assertEquals([\NotAllowedAction::class, 'canPublish'], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le '.$actor.' ne publie pas le brouillon du collectif');

		}

		$this->assertEquals(Contract::DRAFT, $this->reload($eProducer, $eContract)['status'], 'les refus laissent le brouillon fermé');

	}

	public function testOnlyTheProducerPublishesWhatHePrepared(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->assertEquals(Contract::PRODUCER, $eContract['source'], 'le brouillon du producteur est de sa source');

		foreach([self::BUREAU, self::REFERENT, self::REFERENT_OTHER, self::ADHERENT] as $actor) {

			$this->connect($actors[$actor]);

			$this->assertEquals([\NotAllowedAction::class, 'canPublish'], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le '.$actor.' ne publie pas le brouillon du producteur');

		}

		$this->connect($actors[self::PRODUCER]);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le producteur publie son brouillon');

	}

	public function testTheGateDoesNotLiftTheStateRules(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		// Sans produit, des deux côtés.
		$cases = [
			Contract::AMAP => [self::BUREAU, [self::PRODUCER, self::BUREAU, self::REFERENT]],
			Contract::PRODUCER => [self::PRODUCER, [self::PRODUCER]],
		];

		foreach($cases as $source => [$preparer, $publishers]) {

			$eContract = $this->draft($eProducer, $actors[$preparer], $cDistribution, $eCatalog, $eProduct, FALSE);

			$this->assertEquals($source, $eContract['source'], 'le brouillon sans produit du '.$preparer);

			foreach($publishers as $actor) {

				$this->connect($actors[$actor]);

				[$class, $fail] = $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]);

				$this->assertEquals(\FailAction::class, $class, 'le '.$actor.' bute sur un brouillon sans produit de source '.$source);
				$this->assertTrue(str_contains((string)$fail, 'products.empty'), 'le refus du '.$actor.' nomme les produits manquants, rendu '.$fail);

			}

		}

		// Déjà ouvert.
		$eContract = $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct);

		$this->connect($actors[self::BUREAU]);
		ContractLib::publish($this->reload($eProducer, $eContract));

		foreach([self::PRODUCER, self::BUREAU, self::REFERENT] as $actor) {

			$this->connect($actors[$actor]);

			$this->assertEquals([\NotExpectedAction::class, 'acceptPublish'], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le '.$actor.' ne republie pas un contrat ouvert');

		}

	}

	public function testThePublicationIsTraced(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct);

		$eContractDraft = $this->reload($eProducer, $eContract);

		$this->assertEquals(NULL, $eContractDraft['publishedAt'], 'un brouillon n\'a pas de date de publication');
		$this->assertTrue($eContractDraft['publishedBy']->empty(), 'un brouillon n\'a pas d\'auteur de publication');

		$this->setClock('2026-10-03 10:15:00');

		$this->connect($actors[self::REFERENT]);
		ContractLib::publish($eContractDraft);

		$eContractOpen = $this->reload($eProducer, $eContract);

		$this->assertEquals('2026-10-03 10:15:00', $eContractOpen['publishedAt'], 'la publication porte l\'heure du geste');
		$this->assertEquals($actors[self::REFERENT], $eContractOpen['publishedBy']['id'], 'la publication porte le compte du référent');

		// Une copie est un brouillon neuf : elle n'a encore été publiée par personne.
		$this->connect($actors[self::BUREAU]);

		// Le compte que `doDuplicate` pose avant de construire la copie (`Contract::startAt.heldDates`).
		$eContractOpen['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContractOpen['producer']);

		$eContractCopy = $this->reload($eProducer, ContractLib::duplicate($eContractOpen, NULL, ['startAt' => $eContractOpen['startAt'], 'endAt' => $eContractOpen['endAt']]));

		$this->assertEquals(Contract::DRAFT, $eContractCopy['status'], 'la copie est un brouillon');
		$this->assertEquals(NULL, $eContractCopy['publishedAt'], 'la copie n\'hérite pas de la date de publication');
		$this->assertTrue($eContractCopy['publishedBy']->empty(), 'la copie n\'hérite pas de l\'auteur de publication');

	}

	public function testTheProducerLearnsWhenTheCollectivePublishes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$cases = [
			[self::BUREAU, self::BUREAU, 1],
			[self::BUREAU, self::REFERENT, 1],
			// Le producteur qui publie le brouillon du collectif sait ce qu'il fait.
			[self::BUREAU, self::PRODUCER, 0],
			[self::PRODUCER, self::PRODUCER, 0],
		];

		foreach($cases as [$preparer, $publisher, $expected]) {

			$eContract = $this->draft($eProducer, $actors[$preparer], $cDistribution, $eCatalog, $eProduct);

			$this->connect($actors[$publisher]);

			$this->assertEquals($expected, ContractLib::publish($this->reload($eProducer, $eContract)), 'courriels au producteur quand le '.$publisher.' publie le brouillon du '.$preparer);

		}

	}

	public function testThePublishedMail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->reload($eProducer, $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct));

		$eUser = $this->getUser($actors[self::REFERENT]);

		[, $text, $html] = ContractUi::getPublishedMail($eContract, $eUser);

		$url = \Lime::getUrl().ContractUi::urlContract($eProducer['producer'], $eContract);

		foreach(['texte' => $text, 'html' => $html] as $part => $content) {

			$this->assertTrue(str_contains($content, $eContract['name']), 'le '.$part.' nomme le contrat');
			$this->assertTrue(str_contains(\main\MailStructureUi::toText($content), $eStructureAmap['name']), 'le '.$part.' nomme le collectif');
			$this->assertTrue(str_contains($content, \user\UserUi::name($eUser)), 'le '.$part.' nomme celui qui publie');
			$this->assertTrue(str_contains($content, $url), 'le '.$part.' mène à la fiche côté producteur');

		}

	}

	public function testTheHeadSaysWhoPreparedAndPublished(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$this->setClock('2026-10-02 09:00:00');

		$eContract = $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct);

		$eContractDraft = $this->reload($eProducer, $eContract);

		$this->assertEquals([$actors[self::BUREAU], '2026-10-02'], [$eContractDraft['createdBy']['id'], substr($eContractDraft['createdAt'], 0, 10)], 'un brouillon du bureau porte qui l\'a préparé et quand');
		$this->assertTrue($eContractDraft['publishedBy']->empty(), 'un brouillon du bureau n\'a rien de sa publication');

		$this->setClock('2026-10-03 10:15:00');

		$this->connect($actors[self::PRODUCER]);
		ContractLib::publish($eContractDraft);

		$eContractOpen = $this->reload($eProducer, $eContract);

		$this->assertEquals([$actors[self::BUREAU], '2026-10-02'], [$eContractOpen['createdBy']['id'], substr($eContractOpen['createdAt'], 0, 10)], 'la publication garde qui a préparé le contrat');
		$this->assertEquals([$actors[self::PRODUCER], '2026-10-03'], [$eContractOpen['publishedBy']['id'], substr($eContractOpen['publishedAt'], 0, 10)], 'le contrat préparé par le bureau porte le producteur qui l\'a publié');
		$this->assertFalse($eContractOpen['createdBy']->is($eContractOpen['publishedBy']), 'préparé et publié par deux comptes, la fiche nomme les deux');

		$this->setClock('2026-10-04 08:30:00');

		$eContractOwn = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->connect($actors[self::PRODUCER]);
		ContractLib::publish($this->reload($eProducer, $eContractOwn));

		$eContractOwn = $this->reload($eProducer, $eContractOwn);

		$this->assertEquals([$actors[self::PRODUCER], '2026-10-04'], [$eContractOwn['publishedBy']['id'], substr($eContractOwn['publishedAt'], 0, 10)], 'le producteur qui publie son brouillon porte la publication');
		$this->assertTrue($eContractOwn['createdBy']->is($eContractOwn['publishedBy']), 'qui prépare et publie lui-même porte les deux traces, la fiche ne le nomme qu\'une fois');

		// Un contrat d'avant le morceau 1 n'a pas d'auteur, un contrat publié avant ce morceau n'a pas
		// de publieur : la fiche se tait au lieu d'annoncer un inconnu. Écrit par `tune()` et non par
		// `build()`, aucune route ne remettant ces colonnes à vide.
		$this->connect(self::USER);
		$this->tune($eContractOpen, ['createdBy' => new \user\User(), 'publishedBy' => new \user\User()]);

		$eContractLegacy = $this->reload($eProducer, $eContract);

		$this->assertTrue($eContractLegacy['createdBy']->empty() and $eContractLegacy['publishedBy']->empty(), 'un contrat sans trace ne porte ni auteur ni publieur');

	}

	public function testThePublishGestureStaysWithWhoPublishes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->reload($eProducer, $this->draft($eProducer, $actors[self::BUREAU], $cDistribution, $eCatalog, $eProduct));

		// Ce que la page prépare pour l'onglet Souscriptions, posé par les mêmes appels qu'elle.
		$eContract['cSubscription'] = new \Collection();
		$eContract['cContractProduct'] = ContractProductLib::getByContract($eContract);
		SubscriptionLib::fillProductStructure($eContract, $eContract['cContractProduct']);
		ContractProductLib::applyPrices($eContract['cContractProduct']);
		$eContract['placesLeft'] = SubscriptionLib::getPlacesLeft($eContract);
		$eContract['pointsServed'] = ProducerLib::getPointsByAmap($eProducer['amap'])->count();
		$eContract['invoicePeriods'] = [];
		$eContract['invoiceMixed'] = 0;
		$eContract['eCampaign'] = new \selling\Campaign();
		$eContract['cDistribution'] = ContractLib::getDistributionsByContract($eContract);

		foreach([self::BUREAU, self::REFERENT] as $actor) {

			$this->connect($actors[$actor]);

			// Le bloc Souscriptions demande de publier sans bouton : le geste doit être dans l'en-tête.
			$head = new ContractUi()->getHeader($eProducer['amap'], $eProducer, $eContract, Contract::AMAP);

			$this->assertTrue(str_contains($head, 'contract:doPublish'), 'le corps demande au '.$actor.' de publier, et l\'en-tête ne porte plus « Publier »');

		}

		// Un brouillon de la ferme, que le collectif lit sans pouvoir le publier.
		$eContractFarm = $this->reload($eProducer, $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct));
		$eContractFarm['cSubscription'] = new \Collection();
		$eContractFarm['cContractProduct'] = ContractProductLib::getByContract($eContractFarm);
		SubscriptionLib::fillProductStructure($eContractFarm, $eContractFarm['cContractProduct']);
		ContractProductLib::applyPrices($eContractFarm['cContractProduct']);
		$eContractFarm['placesLeft'] = SubscriptionLib::getPlacesLeft($eContractFarm);
		$eContractFarm['pointsServed'] = $eContract['pointsServed'];
		$eContractFarm['cDistribution'] = ContractLib::getDistributionsByContract($eContractFarm);

		$this->connect($actors[self::BUREAU]);

		$block = new ContractUi()->getSubscriptions($eProducer['amap'], $eContractFarm, Contract::AMAP);

		$this->assertFalse(str_contains($block, 'contract:doPublish'), 'le bureau se voit proposer de publier un brouillon de la ferme');

	}

	/**
	 * Le brouillon d'une commande par date se publie par les mêmes portes que le panier de saison, et
	 * les trois écrans qui portent « Publier » le portent aussi sur ce profil.
	 */
	public function testAnOrderByDateDraftPublishes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		foreach([self::PRODUCER, self::BUREAU] as $preparer) {

			$eContract = $this->draft($eProducer, $actors[$preparer], $cDistribution, $eCatalog, $eProduct);

			$this->connect(self::USER);
			$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

			$this->connect($actors[self::PRODUCER]);

			$this->assertTrue($this->reload($eProducer, $eContract)->assertPublish(), 'le producteur ne peut pas publier le brouillon commande par date du '.$preparer);
			$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le producteur ne publie pas le brouillon commande par date du '.$preparer);
			$this->assertEquals(Contract::OPEN, $this->reload($eProducer, $eContract)['status'], 'le brouillon commande par date du '.$preparer.' n\'est pas ouvert');

		}

		$this->connect($actors[self::PRODUCER]);

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->connect(self::USER);
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($actors[self::PRODUCER]);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);

		$head = new ContractUi()->getHeader($eProducer['producer'], $eProducer, $eContract, Contract::PRODUCER);
		$this->assertTrue(str_contains($head, 'contract:doPublish'), 'la tête de la fiche ne porte pas « Publier » sur un brouillon commande par date');

		$this->assertEquals([], $eContract->getPublishRefusals(), 'le brouillon commande par date porte un refus de publication');

		$tunnel = new ContractUi()->getPublish($eProducer['producer'], $eContract);
		$this->assertTrue(str_contains($tunnel, 'contract:doPublish'), 'la dernière marche ne porte pas « Publier » sur un brouillon commande par date');

	}

	public function testEachRefusalKeepsTheDraftClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$cases = [
			// réglages écrits sur le brouillon, refus attendus, fail levé
			'sans période' => [['startAt' => NULL, 'endAt' => NULL], [Contract::PUBLISH_REFUSED_PERIOD], 'Contract::period.missing'],
			'sans distribution livrée' => [['startAt' => $this->day(400), 'endAt' => $this->day(420)], [Contract::PUBLISH_REFUSED_DISTRIBUTIONS], 'Contract::distributions.held'],
			'sans moyen, à chaque distribution' => [['paymentMode' => Contract::SALE, 'paymentMethods' => []], [Contract::PUBLISH_REFUSED_PAYMENT_METHODS], 'Contract::paymentMethods.missing'],
			'sans moyen, par facture' => [['paymentMode' => Contract::INVOICE, 'invoicing' => Contract::MONTHLY, 'paymentMethods' => []], [Contract::PUBLISH_REFUSED_PAYMENT_METHODS], 'Contract::paymentMethods.missing'],
			'sans moyen, par la cagnotte' => [['paymentMode' => Contract::WALLET, 'paymentMethods' => []], [], NULL],
			'sans moyen, avec un échéancier' => [['paymentMode' => Contract::SCHEDULE, 'paymentMethods' => []], [Contract::PUBLISH_REFUSED_PAYMENT_METHODS], 'Contract::paymentMethods.missing'],
		];

		foreach($cases as $case => [$values, $refusals, $fail]) {

			$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

			$this->connect(self::USER);
			$this->tune($eContract, $values);

			$this->connect($actors[self::PRODUCER]);

			$eContract = $this->reload($eProducer, $eContract);
			$eContract['cDistribution'] = ContractLib::getDistributionsByContract($eContract);
			$eContract['cContractProduct'] = ContractProductLib::getByContract($eContract);
			SubscriptionLib::fillProductStructure($eContract, $eContract['cContractProduct']);
			ContractProductLib::applyPrices($eContract['cContractProduct']);

			$this->assertEquals($refusals, $eContract->getPublishRefusals(), $case.' : la liste des refus');

			$failed = NULL;

			try {
				ContractLib::publish($this->reload($eProducer, $eContract));
			} catch(\FailAction $action) {
				$failed = implode(', ', array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(), 0));
			}

			$this->assertEquals($fail, $failed, $case.' : le fail levé par la publication');
			$this->assertEquals($fail === NULL ? Contract::OPEN : Contract::DRAFT, $this->reload($eProducer, $eContract)['status'], $case.' : l\'état relu après la publication');

			if($fail !== NULL) {
				$this->assertDiffer(NULL, AlertUi::getError($fail, [$eContract]), $case.' : le refus part sans un mot');
			}

		}

		// Ce que l'écran rend d'un refus que `acceptPublish()` laisse passer : ni la tête de la fiche ni
		// la dernière marche ne portent le geste, que la publication refuserait.
		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->connect(self::USER);
		$this->tune($eContract, ['paymentMode' => Contract::SALE, 'paymentMethods' => []]);

		$this->connect($actors[self::PRODUCER]);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);

		$this->assertTrue($eContract->assertPublish(), 'témoin : le brouillon sans moyen passe la porte de la page');
		$this->assertFalse(str_contains(new ContractUi()->getHeader($eProducer['producer'], $eProducer, $eContract, Contract::PRODUCER), 'contract:doPublish'), 'la tête de la fiche porte « Publier » sur un brouillon sans moyen');
		$this->assertFalse(str_contains(new ContractUi()->getPublish($eProducer['producer'], $eContract), 'contract:doPublish'), 'la dernière marche porte « Publier » sur un brouillon sans moyen');

		// Le refus « aucune distribution » mène où le bureau choisit les dates du producteur, et
		// seulement qui les choisit : la fiche du producteur est fermée au producteur.
		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->connect(self::USER);
		$this->tune($eContract, ['startAt' => $this->day(400), 'endAt' => $this->day(420)]);

		$held = ProducerUi::urlSheet($eProducer).'#'.DistributionUi::getHeldBlockId($eProducer);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);
		$this->assertTrue(str_contains(new ContractUi()->getSubscriptions($eStructureAmap, $eContract, Contract::AMAP), 'href="'.$held.'"'), 'le bureau ne trouve pas où choisir les dates du producteur');

		$this->connect($actors[self::PRODUCER]);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);
		$this->assertFalse(str_contains(new ContractUi()->getPublish($eProducer['producer'], $eContract), ProducerUi::urlSheet($eProducer)), 'le producteur est mené à une fiche que seul le bureau ouvre');

	}

	public function testAnOrderByDateOpens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, , , $cDistribution, $actors] = $this->stage();

		$this->connect($actors[self::PRODUCER]);

		$input = fn(string $profile) => [
			'producer' => $eProducer['id'],
			'name' => 'zzTest K2c '.$profile.' '.uniqid(),
			'profile' => $profile,
			'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)),
			'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)),
			'subscriptionEndAt' => '',
			'places' => ''
		];

		$contracts = fn() => Contract::model()->whereProducer($eProducer)->count();
		$before = $contracts();

		// La commande par date se compose par le contrat : une AMAP qui n'a pas allumé sa boutique en
		// ligne la crée comme les autres.
		$this->assertFalse(ConfigurationLib::readByStructure($eProducer['amap'])->hasFeature('shop'), 'témoin : la boutique en ligne de l\'AMAP est allumée');
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doCreate', $input(Contract::ORDER_BY_DATE)), 'sans boutique en ligne, la commande par date ne se crée pas');
		$this->assertEquals($before + 1, $contracts(), 'la commande par date n\'a pas été écrite');
		$this->assertEquals(Contract::ORDER_BY_DATE, Contract::model()->select('profile')->whereProducer($eProducer)->sort(['id' => SORT_DESC])->get()['profile'], 'le contrat écrit n\'est pas une commande par date');

	}

	public function testAnOrderByDateDraftDuplicates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->connect(self::USER);
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($actors[self::PRODUCER]);

		$contracts = fn() => Contract::model()->whereProducer($eProducer)->count();
		$before = $contracts();

		$this->assertTrue($this->reload($eProducer, $eContract)->assertDuplicate(), 'la roue ne propose pas de dupliquer un brouillon commande par date');
		$this->assertEquals([\RedirectAction::class, NULL], $this->executePage('amap/contract:doDuplicate', ['id' => $eContract['id'], 'name' => $eContract['name'], 'startAt' => $this->getDeliveryDate($this->nth($cDistribution, 0)), 'endAt' => $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))]), 'la route ne duplique pas un brouillon commande par date');
		$this->assertEquals($before + 1, $contracts(), 'la copie du brouillon commande par date n\'a pas été écrite');

	}

	/**
	 * Un brouillon en commande par date s'ouvre sur une AMAP qui n'a pas allumé sa boutique en ligne :
	 * ses adhérents commandent par le contrat. Aucun refus ne nomme la boutique, et la route publie.
	 */
	public function testWithoutShopAnOrderByDateDraftOpens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->connect(self::USER);
		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($actors[self::PRODUCER]);

		$this->assertFalse(ConfigurationLib::readByStructure($eStructureAmap)->hasFeature('shop'), 'témoin : la boutique en ligne de l\'AMAP est allumée');
		$this->assertEquals([], $this->prepareScreens($eStructureAmap, $eProducer, $eContract)->getPublishRefusals(), 'sans boutique en ligne, le brouillon en commande par date garde un refus');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'sans boutique en ligne, la route ne publie pas le brouillon en commande par date');
		$this->assertEquals(Contract::OPEN, $this->reload($eProducer, $eContract)['status'], 'sans boutique en ligne, le brouillon en commande par date reste fermé');

	}

	/**
	 * Un brouillon dont un produit n'a pas de taux de TVA ne se publie pas chez un producteur
	 * assujetti : publié, il ne se vendrait pas (`Product::acceptVatRate()`). Le refus vient après
	 * celui des produits, se lève par le taux renseigné, et ne mène à la fiche du produit que qui gère
	 * la structure productrice.
	 */
	public function testAProductWithoutVatRateKeepsTheDraftClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		// `conf()` rend l'instance partagée du processus : elle se remet en place pour les cas suivants
		$eStructureProducer = \structure\StructureLib::getById($eProducer['producer']['id']);
		$hasVat = $eStructureProducer->conf()['hasVat'];
		$eStructureProducer->conf()['hasVat'] = TRUE;

		try {
			$this->refuseUnknownRate($eStructureAmap, $eStructureProducer, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors);
		} finally {
			$eStructureProducer->conf()['hasVat'] = $hasVat;
		}

	}

	private function refuseUnknownRate(\structure\Structure $eStructureAmap, \structure\Structure $eStructureProducer, Producer $eProducer, \catalog\Catalog $eCatalog, \product\Product $eProduct, \Collection $cDistribution, array $actors): void {

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		// Écrire le brouillon fait oublier le mémo de la configuration : l'assujettissement se pose après
		$eStructureProducer->conf()['hasVat'] = TRUE;

		// Le taux se pose sans `build()` : le formulaire du produit l'accepte, c'est la publication qui le refuse
		\product\Product::model()->update($eProduct, ['vat' => \product\ProductSetting::VAT_UNKNOWN]);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);

		$this->assertEquals([Contract::PUBLISH_REFUSED_VAT], $eContract->getPublishRefusals(), 'le produit sans taux ne refuse pas la publication');
		$this->assertEquals([$eProduct['id']], $eContract->getProductsVatRateMissing()->getColumnCollection('product')->getIds(), 'le produit sans taux n\'est pas celui que le refus nomme');

		$failed = NULL;

		try {
			ContractLib::publish($this->reload($eProducer, $eContract));
		} catch(\FailAction $action) {
			$failed = implode(', ', array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(), 0));
		}

		$this->assertEquals('Contract::products.vat', $failed, 'la publication ne lève pas le refus de TVA');
		$this->assertEquals(Contract::DRAFT, $this->reload($eProducer, $eContract)['status'], 'le brouillon au produit sans taux est publié');
		$this->assertDiffer(NULL, AlertUi::getError('Contract::products.vat', [$eContract]), 'le refus de TVA part sans un mot');

		// Le geste qui lève le refus n'est donné qu'à qui règle le taux, sur la fiche du produit
		$url = \product\ProductUi::url($eProduct);

		$this->assertTrue(str_contains(new ContractUi()->getPublish($eProducer['producer'], $eContract), 'href="'.$url.'"'), 'le producteur n\'est pas mené à la fiche du produit sans taux');

		$this->connect(self::USER);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);
		$this->assertFalse(str_contains(new ContractUi()->getSubscriptions($eStructureAmap, $eContract, Contract::AMAP), 'href="'.$url.'"'), 'le bureau est mené à une fiche produit qu\'il ne gère pas');

		// Le taux renseigné, le même brouillon se publie
		$this->connect($actors[self::PRODUCER]);

		\product\Product::model()->update($eProduct, ['vat' => array_search(0.0, \product\ProductSetting::getVatRates($eStructureProducer), TRUE)]);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);
		$this->assertEquals([], $eContract->getPublishRefusals(), 'le taux renseigné, un refus demeure');

		ContractLib::publish($this->reload($eProducer, $eContract));
		$this->assertEquals(Contract::OPEN, $this->reload($eProducer, $eContract)['status'], 'le taux renseigné, le brouillon ne se publie pas');

	}

	/**
	 * Un panier de saison dont une formule est à prix négatif ne se publie pas : l'adhérent souscrit un
	 * seul produit, et avec celui-ci le total de chaque distribution serait sous zéro. Une commande par
	 * date se refuse quand toutes ses lignes sont négatives, et se publie dès qu'une ligne positive
	 * permet un total positif ou nul. La phrase nomme le produit et le total, à la marche 3, sur
	 * l'onglet Produits et à la dernière marche.
	 */
	public function testANegativeTotalKeepsTheDraftClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		// Une consigne du catalogue, à côté de la formule du décor
		$eProductDeposit = $this->product(-12.5);
		$this->offer($eCatalog, $eProductDeposit);

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);
		$this->line($eContract, $eProductDeposit, $eCatalog);

		$eContract = $this->prepareScreens($eStructureAmap, $eProducer, $eContract);

		$this->assertEquals([Contract::PUBLISH_REFUSED_NEGATIVE], $eContract->getPublishRefusals(), 'un panier de saison à formule négative ne refuse pas la publication');
		$this->assertEquals([$eProductDeposit['id']], $eContract->getProductsTotalNegative()->getColumnCollection('product')->getIds(), 'le refus ne nomme pas la formule négative');

		$this->assertEquals('Contract::products.negative', $this->publishFailed($eProducer, $eContract), 'la publication ne lève pas le refus du total négatif');
		$this->assertEquals(Contract::DRAFT, $this->reload($eProducer, $eContract)['status'], 'le panier de saison à formule négative est publié');
		$this->assertDiffer(NULL, AlertUi::getError('Contract::products.negative', [$eContract]), 'le refus du total négatif part sans un mot');

		$tunnel = $this->renderView('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/produits', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/produits');
		$this->assertTrue($tunnel !== '', 'la marche 3 ne se rend pas sur un total négatif');

		$this->connect(self::USER);

		$tab = $this->renderView('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/produits', 'amap/contract', '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits');
		$this->assertTrue($tab !== '', 'l\'onglet Produits du brouillon ne se rend pas sur un total négatif');

		// Commande par date : la consigne seule refuse, avec une ligne positive le contrat se publie
		$this->connect($actors[self::PRODUCER]);

		$eContractOrder = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct, withProduct: FALSE);

		$this->connect(self::USER);
		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);
		$this->connect($actors[self::PRODUCER]);

		$this->line($eContractOrder, $eProductDeposit, $eCatalog, NULL);

		$this->assertEquals('Contract::products.negative', $this->publishFailed($eProducer, $eContractOrder), 'une commande par date toute négative se publie');
		$this->assertEquals(Contract::DRAFT, $this->reload($eProducer, $eContractOrder)['status'], 'une commande par date toute négative est publiée');

		$this->line($eContractOrder, $eProduct, $eCatalog, NULL);

		$this->assertEquals(NULL, $this->publishFailed($eProducer, $eContractOrder), 'une commande par date avec une consigne et une ligne positive est refusée');
		$this->assertEquals(Contract::OPEN, $this->reload($eProducer, $eContractOrder)['status'], 'une commande par date avec une consigne et une ligne positive ne se publie pas');

	}

	/**
	 * La dernière marche nomme les catalogues que la publication pose dans la boutique de l'AMAP, et
	 * eux seuls : la marche et la publication les lisent par `ContractLib::getShopCatalogs()`.
	 */
	public function testTheLastStepNamesTheCatalogsEnteringTheShop(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eShop = \shop\ShopLib::getByAmap($eStructureAmap);

		$eCatalogOther = $this->ownCatalog($eShop);
		$eProductOther = $this->product();
		$this->offer($eCatalogOther, $eProductOther);

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$this->assertEquals([$eCatalog['id']], $this->catalogsShown($eProducer, $eContract), 'la marche ne nomme pas le catalogue de la ligne');

		$this->line($eContract, $eProductOther, $eCatalogOther);
		$this->line($eContract, $this->product(), new \catalog\Catalog());

		$this->assertEquals([$eCatalog['id'], $eCatalogOther['id']], $this->catalogsShown($eProducer, $eContract), 'la marche ne nomme pas chacun des deux catalogues, ou nomme la ligne au prix de base');

		// L'écran rendu par la vue, et non la seule donnée : un bloc retiré de `getRules()` laisserait la
		// route poser les catalogues sans que la marche les montre.
		$step = $this->publishStep($eProducer, $eContract);

		foreach([$eCatalog, $eCatalogOther] as $eCatalogShown) {
			$this->assertTrue(str_contains($step, '?catalog='.$eCatalogShown['id'].'"'), 'la marche ne mène pas au catalogue '.$eCatalogShown['id']);
		}

		// Les catalogues annoncés sont ceux que la publication pose : un rayon par catalogue.
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/contract:doPublish', ['id' => $eContract['id']]), 'le producteur ne publie pas le brouillon à deux catalogues');

		foreach([$eCatalog, $eCatalogOther] as $eCatalogShown) {
			$this->assertEquals(1, \shop\Range::model()->whereShop($eShop)->whereCatalog($eCatalogShown)->count(), 'la publication ne pose pas le rayon d\'un catalogue que la marche nommait');
		}

		$eContractBase = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct, withProduct: FALSE);
		$this->line($eContractBase, $eProduct, new \catalog\Catalog());

		$this->assertEquals([], $this->catalogsShown($eProducer, $eContractBase), 'la marche nomme un catalogue pour un contrat au prix de base');
		$this->assertFalse(str_contains($this->publishStep($eProducer, $eContractBase), '?catalog='), 'la marche mène à un catalogue pour un contrat au prix de base');

		// Sans `build()` ni Lib : ce test éprouve l'AMAP née avant que sa boutique ne soit posée, un état
		// qu'aucun geste du produit ne recrée, et la transaction de la méthode le défait.
		\shop\Shop::model()->update($eShop, ['status' => \shop\Shop::DELETED]);

		$this->assertEquals([], $this->catalogsShown($eProducer, $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct)), 'la marche nomme un catalogue dans une AMAP sans boutique');

	}

	/**
	 * La dernière marche relit la description que l'adhérent lira sur la carte du contrat : la route
	 * la porte avec le brouillon, la marche la rend échappée, et un brouillon sans description n'en
	 * porte aucune.
	 */
	public function testTheLastStepShowsTheDescription(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors] = $this->stage();

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER], $cDistribution, $eCatalog, $eProduct);

		$path = 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/publier';

		$read = function() use($path): ?string {

			$this->forgetSeed();

			return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path, [], 'GET'))->eContract['description'];

		};

		$this->assertEquals(NULL, $read(), 'la route de la dernière marche porte une description pour un brouillon qui n\'en a pas');

		$description = 'Pains <b>au levain</b> & "brioches"';

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesPresentation(), ['description' => $description], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('description refusée : '.json_encode($fw->get())));

		ContractLib::update($eContract, ContractLib::getPropertiesPresentation());

		$this->assertEquals($description, $read(), 'la route de la dernière marche ne porte pas la description du brouillon');

		$step = $this->publishStep($eProducer, $eContract);

		$this->assertTrue(str_contains($step, encode($description)), 'la dernière marche ne montre pas la description échappée');
		$this->assertFalse(str_contains($step, '<b>au levain</b>'), 'la dernière marche sort la description sans l\'échapper');

	}

	/** Les catalogues que la route de la dernière marche pose pour la relecture du brouillon. */
	private function catalogsShown(Producer $eProducer, Contract $eContract): array {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/publier', [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return $data->eContract['cCatalogShop']->getIds();

	}

	/** La dernière marche du brouillon, rendue par sa vue. */
	private function publishStep(Producer $eProducer, Contract $eContract): string {

		$this->forgetSeed();

		return $this->renderView('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/publier', 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}/publier');

	}

	/** Le fail que la publication lève, NULL quand elle passe. */
	private function publishFailed(Producer $eProducer, Contract $eContract): ?string {

		try {
			ContractLib::publish($this->reload($eProducer, $eContract));
		} catch(\FailAction $action) {
			return implode(', ', array_column(new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action)->format(), 0));
		}

		return NULL;

	}

	/**
	 * La saison tenue par le producteur, son catalogue et son produit, et les cinq personnes. Aucun
	 * contrat : chaque cas prépare le sien, au nom de qui décide de sa source.
	 *
	 * @return array{0: \structure\Structure, 1: Producer, 2: \catalog\Catalog, 3: \product\Product, 4: \Collection, 5: array<string, int>}
	 */
	private function stage(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);

		$eShop = $this->shop($eStructureAmap);
		$this->point($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$eCatalog = $this->ownCatalog($eShop);
		$eProduct = $this->product();

		$this->offer($eCatalog, $eProduct);

		$actors = $this->actors($eProducer);

		return [$eStructureAmap, $eProducer, $eCatalog, $eProduct, $cDistribution, $actors];

	}

	/**
	 * Un brouillon préparé par la personne passée, sur toute la saison. La ligne de produit s'écrit
	 * par le Lib, comme le producteur la pose depuis sa fiche.
	 */
	private function draft(Producer $eProducer, int $user, \Collection $cDistribution, \catalog\Catalog $eCatalog, \product\Product $eProduct, bool $withProduct = TRUE): Contract {

		$this->connect($user);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		if($withProduct) {
			$this->line($eContract, $eProduct, $eCatalog);
		}

		return $eContract;

	}

	private function reload(Producer $eProducer, Contract $eContract): Contract {
		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);
	}

	/**
	 * Le brouillon relu avec ce que les pages de la fiche et de la dernière marche lui posent, pour
	 * en rendre la tête, le bloc Souscriptions et la marche.
	 */
	private function prepareScreens(\structure\Structure $eStructureAmap, Producer $eProducer, Contract $eContract): Contract {

		$eContract = $this->reload($eProducer, $eContract);

		ContractLib::prepareSettings($eContract);
		ContractLib::fillScheduleDates($eContract);

		$eContract['cContractProduct'] = ContractProductLib::getByContract($eContract);
		SubscriptionLib::fillProductStructure($eContract, $eContract['cContractProduct']);
		ContractProductLib::applyPrices($eContract['cContractProduct']);

		ContractProductLib::fillAmounts($eContract);
		$eContract['cSubscription'] = new \Collection();
		$eContract['placesLeft'] = SubscriptionLib::getPlacesLeft($eContract);
		$eContract['pointsServed'] = ProducerLib::getPointsByAmap($eProducer['amap'])->count();
		$eContract['hasRenewSources'] = FALSE;
		$eContract['eCampaign'] = new \selling\Campaign();
		$eContract['invoicePeriods'] = [];
		$eContract['invoiceMixed'] = 0;

		// Ce que la route `publier` pose pour la dernière marche, qui rend chaque règle et ses contradictions.
		$eContract['cMethodAccepted'] = ContractLib::getPaymentMethods($eContract);
		$eContract['changeRank'] = SubscriptionRequestLib::getChangeRank($eContract, $eContract['cDistribution']->count());
		$eContract['conflicts'] = ContractLib::getConflicts($eContract);
		[, $eContract['cCatalogShop']] = ContractLib::getShopCatalogs($eContract);

		// Le compte que la route pose sur le rattachement du contrat : la marche n'offre de choisir ses
		// dates que sur une AMAP qui a des distributions à venir (`Producer::acceptUpdateDates()`).
		DistributionLib::fillDistributionsDesignableByProducers(new \Collection([$eContract['producer']['id'] => $eContract['producer']]));

		// Les dates que le producteur tient, que la route pose aussi : la barre rouvre « La période »
		// d'un brouillon qui en tient (`Contract::acceptUpdatePeriod()`).
		$eContract['producer']['holds'] = DistributionHolderLib::countUpcomingByProducer($eContract['producer']);

		$eProducer['amap'] = $eStructureAmap;

		return $eContract;

	}

	/**
	 * Les cinq personnes du décor par leur identifiant, le référent désigné sur le rattachement passé,
	 * son voisin sur celui de la seconde structure.
	 *
	 * @return array<string, int>
	 */
	private function actors(Producer $eProducer): array {

		$this->connect(self::USER);

		$eProducerOther = $this->link($this->structureSecond);

		$eStructureAmap = $this->getStructure($this->amap);

		$eUserReferent = $this->createUser('zztest.publication.referent@example.org', 'Référent');
		$eUserReferentOther = $this->createUser('zztest.publication.voisin@example.org', 'Voisin');
		$eUserAdherent = $this->createUser('zztest.publication.adherent@example.org', 'Adhérent');

		$this->customer($eStructureAmap, 'zzReferent', $eUserReferent);
		$this->customer($eStructureAmap, 'zzVoisin', $eUserReferentOther);
		$this->customer($eStructureAmap, 'zzAdherent', $eUserAdherent);

		$this->designate($eProducer, $eUserReferent);
		$this->designate($eProducerOther, $eUserReferentOther);

		return [
			self::PRODUCER => $this->userProducer,
			self::BUREAU => self::USER,
			self::REFERENT => $eUserReferent['id'],
			self::REFERENT_OTHER => $eUserReferentOther['id'],
			self::ADHERENT => $eUserAdherent['id'],
		];

	}

	private function createUser(string $email, string $lastName): \user\User {

		// Construit à la main comme dans `ReferentTest::createUser()` : l'inscription construit le
		// compte avec son mot de passe et sa confirmation, que ces comptes de décor n'ont pas, et
		// aucun ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte '.$email.' : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	/** La désignation par le panneau du bureau, `build()` compris. */
	private function designate(Producer $eProducer, \user\User $eUser): void {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

	}

}
?>
