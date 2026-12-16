<?php
namespace amap;

/**
 * Les contrats lus depuis la fiche du producteur, côté collectif.
 *
 * Ce qui s'y prouve, sur les cinq personnes de `ContractPrepare.t.php` : le producteur qui gère la
 * ferme, le bureau du collectif, le référent que ce producteur a désigné, le référent d'un autre
 * producteur du même collectif, et un adhérent sans rôle.
 * 1. les adresses `/ferme/{amap}/producteurs/{producer}/contrats…` s'ouvrent au bureau et au
 *    référent désigné, et à eux seuls ; la marche « publier » n'y existe pas ;
 * 2. créer, dupliquer et supprimer ramènent du côté d'où part le geste, que le POST nomme par
 *    `origin=amap`, et du côté de la ferme sans lui ;
 * 3. publier un contrat que le producteur a préparé, enregistrer les produits et supprimer une
 *    souscription restent refusés au bureau et au référent, même depuis ces adresses ; ce qu'ils
 *    publient de ce qu'ils ont préparé se prouve dans `ContractPublish.t.php` ;
 * 4. l'écran ne leur offre ni l'ajout de produit, ni le lien vers une souscription de la
 *    structure productrice ; leur bouton d'inscription se prouve dans `SubscriptionEnroll.t.php` ;
 * 5. le bloc des contrats de la fiche s'arrête à quatre contrats, et compte ceux qui restent derrière ;
 * 6. le tunnel du collectif ne compte que les deux marches qu'il franchit, celui de la ferme les cinq ;
 * 7. la fiche du producteur ramène le bureau et le référent à la liste des producteurs du collectif ;
 * 8. la fiche prépare ses contrats comme la page Contrats du bureau, brouillon sans période, contrat
 *    qui court et terminé compris, et garde le bloc vide pour un producteur sans contrat ;
 * 9. son calendrier est celui de l'écran du producteur, et une date n'y ouvre que ce que le lecteur
 *    a le droit d'ouvrir : la feuille de la distribution pour le bureau, rien pour un référent, et
 *    jamais la fiche d'une date de la ferme.
 *
 * Décor : celui de `SubscriptionFixtureTest`, dont l'AMAP a pour propriétaire `USER`, qui fait le
 * bureau. Les comptes du référent, de son voisin et de l'adhérent sont semés comme dans
 * `ContractPrepare.t.php`, dont les méthodes de décor sont privées : elles sont réécrites ici plutôt
 * que partagées, ce fichier-là appartenant à un autre lot.
 *
 * Lancement : dev/test package=amap file=ContractAmapSide
 */
class ContractAmapSideTest extends SubscriptionFixtureTest {

	const PRODUCER = 'producteur';
	const BUREAU = 'bureau';
	const REFERENT = 'référent désigné';
	const REFERENT_OTHER = 'référent d\'un autre producteur';
	const ADHERENT = 'adhérent';

	/** Ceux qui lisent les contrats depuis la fiche du producteur. */
	const COLLECTIVE = [self::BUREAU, self::REFERENT];

	public function testCollectiveAddressesOpenToBureauAndReferentOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$actors = $this->actors($eProducer);

		$eContract = $this->draft($eProducer, $actors[self::PRODUCER]);

		$base = 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats';

		$expected = [
			self::PRODUCER => [\NotAllowedAction::class, 'canAmapCollective'],
			self::BUREAU => [\DynamicAction::class, NULL],
			self::REFERENT => [\DynamicAction::class, NULL],
			self::REFERENT_OTHER => [\NotAllowedAction::class, 'canRead'],
			self::ADHERENT => [\NotAllowedAction::class, 'canAmapCollective'],
		];

		foreach(['', '/'.$eContract['id'], '/'.$eContract['id'].'/distributions', '/'.$eContract['id'].'/produits', '/'.$eContract['id'].'/reglages'] as $path) {

			foreach($actors as $actor => $user) {

				$this->connect($user);

				$this->assertEquals($expected[$actor], $this->executePage($base.$path, [], 'GET'), $base.$path.' pour le '.$actor);

			}

		}

		// Le contrat d'un autre rattachement ne se lit pas sous celui-ci, même pour le bureau.
		$eProducerOther = Producer::model()
			->select(Producer::getSelection())
			->whereAmap($this->amap)
			->whereProducer($this->structureSecond)
			->get();

		$this->connect(self::USER);

		$this->assertTrue(
			$this->executePage('ferme/'.$this->amap.'/producteurs/'.$eProducerOther['id'].'/contrats/'.$eContract['id'], [], 'GET')[0] !== \ViewAction::class,
			'un contrat ne se lit que sous son propre rattachement'
		);

	}

	public function testThePublishStepIsNotServedOnTheCollectiveSide(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$actors = $this->actors($eProducer);

		$eContract = $this->draft($eProducer, $actors[self::BUREAU]);

		$this->connect(self::USER);

		$this->assertTrue(
			$this->executePage('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/publier', [], 'GET')[0] !== \ViewAction::class,
			'la marche « publier » n\'existe pas côté collectif'
		);

		// Témoin : la même marche s'ouvre au producteur, sous ses propres adresses.
		$this->connect($actors[self::PRODUCER]);

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'].'/publier', [], 'GET'),
			'témoin : la marche « publier » s\'ouvre côté ferme'
		);

	}

	public function testOriginBringsTheCollectiveBackToItsSide(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$actors = $this->actors($eProducer);

		// Les gestes créent et dupliquent : le producteur tient une date.
		$this->holdDate($eProducer);

		$sideAmap = '/ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats';
		$sideProducer = '/ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats';

		foreach(self::COLLECTIVE as $actor) {

			foreach(['amap' => $sideAmap, '' => $sideProducer] as $origin => $side) {

				$this->connect($actors[$actor]);

				// Créer
				[$class, $url] = $this->redirect($this->executePageAction('amap/contract:doCreate', [
					'producer' => $eProducer['id'],
					'name' => 'zzTest G5 côté '.$actor,
					'profile' => Contract::SEASON_BASKET,
					'startAt' => \Clock::date(),
					'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 3 months')),
					'subscriptionEndAt' => '',
					'places' => '',
					'origin' => $origin
				]));

				$eContract = $this->last($eProducer);

				$this->assertEquals(\RedirectAction::class, $class, 'le '.$actor.' crée un contrat, origine « '.$origin.' »');
				$this->assertEquals($side.'/'.$eContract['id'].'/produits?success='.urlencode('amap\Contract::created'), $url, 'après la création par le '.$actor.', origine « '.$origin.' »');

				// Dupliquer
				[$class, $url] = $this->redirect($this->executePageAction('amap/contract:doDuplicate', ['id' => $eContract['id'], 'name' => 'zzTest copie '.uniqid(), 'startAt' => \Clock::date(), 'endAt' => date('Y-m-d', strtotime(\Clock::date().' + 3 months')), 'origin' => $origin]));

				$eContractCopy = $this->last($eProducer);

				$this->assertEquals(\RedirectAction::class, $class, 'le '.$actor.' duplique, origine « '.$origin.' »');
				$this->assertTrue($eContractCopy->is($eContract) === FALSE, 'la copie du '.$actor.' est une autre ligne');
				$this->assertEquals($side.'/'.$eContractCopy['id'].'/produits?success='.urlencode('amap\Contract::duplicated'), $url, 'après la duplication par le '.$actor.', origine « '.$origin.' »');

				// Supprimer
				[$class, $url] = $this->redirect($this->executePageAction('amap/contract:doDelete', ['id' => $eContractCopy['id'], 'origin' => $origin]));

				$this->assertEquals(\RedirectAction::class, $class, 'le '.$actor.' supprime, origine « '.$origin.' »');
				$this->assertEquals($side.'?success='.urlencode('amap\Contract::deleted'), $url, 'après la suppression par le '.$actor.', origine « '.$origin.' »');

			}

		}

	}

	public function testProducerGesturesStayClosedToTheCollective(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$actors = $this->actors($eProducer);

		$this->connect($actors[self::PRODUCER]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'zzSouscripteur'), $eProduct, $ePoint, $cDistribution);

		// Le côté du décor dépend du compte qui le monte : il est fixé ici, puisque seul un contrat
		// préparé par le producteur reste fermé au collectif à la publication.
		$this->tune($eContract, ['source' => Contract::PRODUCER]);

		$gestures = [
			'amap/contract:doPublish' => [['id' => $eContract['id'], 'origin' => 'amap'], 'canPublish'],
			'amap/contract:doUpdateProducts' => [['id' => $eContract['id'], 'origin' => 'amap'], 'canUpdate'],
			'amap/subscription:doDelete' => [['id' => $eSubscription['id'], 'origin' => 'amap'], 'canDelete'],
		];

		foreach($gestures as $route => [$input, $right]) {

			foreach(self::COLLECTIVE as $actor) {

				$this->connect($actors[$actor]);

				$this->assertEquals([\NotAllowedAction::class, $right], $this->executePage($route, $input), $route.' est refusé au '.$actor);

			}

			// Témoin : le producteur passe le droit, pour buter le cas échéant sur l'état.
			$this->connect($actors[self::PRODUCER]);

			$result = $this->executePage($route, $input);
			$this->assertTrue($result !== [\NotAllowedAction::class, $right], 'témoin : '.$route.' passe le droit du producteur, rendu '.json_encode($result));

		}

	}

	public function testTheCollectiveReadsWhoAddsTheProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$actors = $this->actors($eProducer);

		$eContract = $this->draft($eProducer, $actors[self::BUREAU]);

		foreach(self::COLLECTIVE as $actor) {

			$this->connect($actors[$actor]);

			foreach(['' => '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}', '/produits' => '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}/produits'] as $tab => $view) {

				$html = $this->renderView('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'].$tab, 'amap/contract', $view);

				$this->assertFalse(str_contains($html, 'Ajouter un produit au contrat'), 'pas d\'ajout de produit pour le '.$actor.' sur '.$view);

			}

		}

		// Témoin : la ferme garde son bouton, sur l'onglet Souscriptions. Son onglet Produits est alors
		// la marche du tunnel, qui ne pose pas le même bouton.
		$this->connect($actors[self::PRODUCER]);

		$html = $this->renderView('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'], 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}');

		$this->assertTrue(str_contains($html, 'Ajouter un produit au contrat'), 'témoin : la ferme ajoute ses produits');

	}

	public function testTheCollectiveTunnelCountsOneStep(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Deux types de contrat s'ouvrent, donc la marche qui le choisit compte : le collectif en a
		// deux, la ferme cinq.
		$this->assertTrue(Contract::hasProfileChoice(), 'le témoin : deux types de contrat s\'ouvrent');
		$this->assertEquals([1, 2], array_keys(ContractUi::getTunnelSteps(Contract::AMAP)), 'deux marches pour le collectif, le type de contrat et la période');
		$this->assertEquals(5, count(ContractUi::getTunnelSteps(Contract::PRODUCER)), 'témoin : cinq marches pour la ferme');

	}

	/**
	 * Le collectif lie ses souscripteurs à sa propre fiche, jamais à celle de la structure productrice.
	 * Que le bureau comme le référent désigné y inscrivent est éprouvé par `SubscriptionEnrollTest`,
	 * sur la cible du bouton.
	 */
	public function testTheCollectiveSideLinksOnlyItsOwnScreens(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$actors = $this->actors($eProducer);

		$this->connect($actors[self::PRODUCER]);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'zzSouscripteur'), $eProduct, $ePoint, $cDistribution);

		foreach(self::COLLECTIVE as $actor) {

			$this->connect($actors[$actor]);

			$html = $this->renderView('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats/'.$eContract['id'], 'amap/contract', '/ferme/{id}/producteurs/{producer}/contrats/{contract@int}');

			$this->assertTrue(str_contains($html, '/producteurs/'.$eProducer['id'].'/souscriptions/'), 'le '.$actor.' ne trouve pas la fiche du collectif');
			$this->assertFalse(str_contains($html, '/amap/'.$eProducer['id'].'/'), 'le contrat vu du collectif mène à un écran de la structure productrice pour le '.$actor);

		}

		// Témoin : la ferme lie ses souscripteurs et inscrit.
		$this->connect($actors[self::PRODUCER]);

		$html = $this->renderView('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id'], 'amap/contract', '/ferme/{id}/amap/{amap}/contrats/{contract@int}');

		$this->assertTrue(str_contains($html, '/souscriptions/'), 'témoin : la ferme lie ses souscripteurs');
		$this->assertTrue(str_contains($html, 'Inscrire un adhérent'), 'témoin : la ferme inscrit');

	}

	public function testTheSheetShowsFourContractsAndLinksBeyond(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		$sheet = 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'];

		for($contracts = 1; $contracts <= ContractUi::SHEET_CONTRACTS; $contracts++) {
			$this->draft($eProducer, $this->userProducer);
		}

		$this->connect(self::USER);

		$eProducerSheet = $this->sheet($sheet);

		$this->assertEquals([4, 4, 4], [$eProducerSheet['cContract']->count(), $eProducerSheet['contractsShown'], $eProducerSheet['contractsCurrent']], 'quatre contrats, quatre dans le bloc, aucun derrière');

		$this->draft($eProducer, $this->userProducer);

		$this->connect(self::USER);

		$eProducerSheet = $this->sheet($sheet);

		$this->assertEquals([4, 5, 5], [$eProducerSheet['cContract']->count(), $eProducerSheet['contractsShown'], $eProducerSheet['contractsCurrent']], 'cinq contrats, toujours quatre dans le bloc, un derrière');

	}

	/**
	 * Un contrat ouvert qui court, un brouillon sans période et un contrat terminé : la fiche garde les
	 * deux premiers, chacun préparé comme sur la page Contrats du producteur côté collectif, que
	 * `getListRecord()` lit des deux côtés, et met le terminé dans la même pile qu'elle. Elle compte
	 * les contrats comme l'onglet Contrats de l'écran du producteur, le terminé hors du compte.
	 */
	public function testTheSheetPreparesItsContractsLikeTheContractsPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContractRunning, , , $cDistribution] = $this->scene(4);

		$eProducer = $this->producer($eContractRunning);

		// La saison du décor commence demain : le contrat court dès qu'elle a commencé.
		$this->movePeriod($eContractRunning, $this->day(-7), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)));

		$eContractDraft = $this->draftWithoutPeriod($eProducer, $cDistribution);
		$this->hold($eProducer, $cDistribution, ...iterator_to_array($cDistribution, FALSE));

		$eContractFinished = $this->draft($eProducer, $this->userProducer);
		$this->open($eContractFinished);
		$this->movePeriod($eContractFinished, $this->day(-60), $this->day(-30));

		$this->connect($this->userProducer);

		$dataProducer = $this->viewData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id']);

		$this->connect(self::USER);

		$eProducerSheet = $this->sheet('ferme/'.$this->amap.'/producteurs/'.$eProducer['id']);
		$dataList = $this->viewData('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats');

		$this->assertEquals(
			[[$eContractRunning['id'], $eContractDraft['id']], [$eContractFinished['id']], 2],
			[$eProducerSheet['cContract']->getIds(), $eProducerSheet['cContractFinished']->getIds(), $eProducerSheet['contractsCurrent']],
			'la fiche garde le contrat qui court puis le brouillon, met le terminé dans la pile et ne le compte pas'
		);

		$this->assertEquals($dataProducer->eProducer['contractsCurrent'], $eProducerSheet['contractsCurrent'], 'la fiche ne compte pas les contrats comme l\'onglet Contrats du producteur');

		$this->assertEquals(
			[$dataList->cContract->getIds(), $dataList->cContractFinished->getIds(), $dataList->finishedOlder, $dataList->finishedPlaces],
			[$eProducerSheet['cContract']->getIds(), $eProducerSheet['cContractFinished']->getIds(), $eProducerSheet['finishedOlder'], $eProducerSheet['finishedPlaces']],
			'la fiche ne partage pas les contrats comme la page Contrats où mène son lien'
		);

		$this->assertEquals(
			[Contract::STAGE_RUNNING, Contract::DRAFT],
			array_map(fn(Contract $eContract) => $eContract->getStage(), iterator_to_array($eProducerSheet['cContract'], FALSE)),
			'témoin : le décor pose un contrat qui court et un brouillon'
		);

		$read = fn(Contract $eContract) => [
			$eContract['subscriptionsUntil'],
			$eContract['nextDistribution']->empty() ? NULL : $eContract['nextDistribution']['id'],
			$eContract['subscribersCount'],
			$eContract['placesTaken'],
			$eContract['signed'],
			$eContract['deliveredAmount'],
			$eContract['renewable'],
			$eContract['cDistribution']->getIds()
		];

		foreach($eProducerSheet['cContract'] as $eContract) {

			$this->assertTrue($dataList->cContract->offsetExists($eContract['id']), 'la page Contrats montre aussi le contrat '.$eContract['id']);

			$this->assertEquals($read($dataList->cContract[$eContract['id']]), $read($eContract), 'la fiche lit le contrat '.$eContract['id'].' comme la page Contrats');

		}

		$this->assertTrue($eProducerSheet['cContract'][$eContractRunning['id']]['signed'] !== NULL, 'témoin : le contrat qui court porte le bilan de la page Contrats');

	}

	/** Un producteur sans contrat : le bloc vide. */
	public function testTheSheetOfAProducerWithoutContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		$this->connect(self::USER);

		$eProducerSheet = $this->sheet('ferme/'.$this->amap.'/producteurs/'.$eProducer['id']);

		$this->assertEquals([0, [], []], [$eProducerSheet['contractsCurrent'], $eProducerSheet['cContract']->getIds(), $eProducerSheet['cContractFinished']->getIds()], 'aucun contrat, aucun dans le bloc ni dans la pile');

	}

	/**
	 * Le calendrier de la fiche est celui que l'écran du producteur prépare, date annulée par l'AMAP
	 * comprise, et une date tenue n'y ouvre que ce que le lecteur a le droit d'ouvrir.
	 */
	public function testTheSheetCalendarIsTheProducerOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eContract, , , $cDistribution] = $this->scene(4);

		$eProducer = $this->producer($eContract);
		$actors = $this->actors($eProducer);

		$eDistributionCanceled = $this->nth($cDistribution, 1);
		$eDistributionCanceled['status'] = Distribution::CANCELED;

		// L'annulation par le bureau, réduite à ce que le calendrier lit : l'état de la date. Son geste,
		// ses courriels et ses reports se prouvent dans `DistributionCancel*.t.php`.
		Distribution::model()->select(['status'])->update($eDistributionCanceled);

		$this->connect($this->userProducer);

		$dataProducer = $this->viewData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id']);

		$this->connect($actors[self::BUREAU]);

		$sheet = 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'];
		$dataBureau = $this->viewData($sheet);

		$this->assertEquals($this->calendar($dataProducer->months), $this->calendar($dataBureau->months), 'la fiche ne lit pas le calendrier de l\'écran du producteur');

		$days = array_merge(...array_values($this->calendar($dataBureau->months)));

		$this->assertEquals(
			[3, 1],
			[count(array_filter($days, fn(string $day) => str_starts_with($day, 'tenue'))), count(array_filter($days, fn(string $day) => str_starts_with($day, 'annulée')))],
			'témoin : trois dates tenues et une annulée par l\'AMAP'
		);

		// La cible d'un jour est un attribut dont dépend le geste : le bureau ouvre la feuille de la
		// distribution, jamais `heldDeck`, la route de la ferme.
		$eDistributionHeld = $dataBureau->cDistributionHeld->first();

		$opens = fn(string $html) => [
			str_contains($html, 'href="'.SheetUi::url($eDistributionHeld).'"'),
			str_contains($html, '/amap/index:heldDeck')
		];

		$this->assertEquals([TRUE, FALSE], $opens(new DistributionUi()->getHeldBlock($dataBureau->eProducer, $dataBureau->cDistributionHeld, $dataBureau->months)), 'le bureau n\'ouvre pas la feuille de la distribution depuis la fiche');

		$this->connect($actors[self::REFERENT]);

		$dataReferent = $this->viewData($sheet);

		$this->assertEquals([FALSE, FALSE], $opens(new DistributionUi()->getHeldBlock($dataReferent->eProducer, $dataReferent->cDistributionHeld, $dataReferent->months)), 'le référent ouvre une date qu\'il n\'a pas le droit d\'ouvrir');

		$this->connect($this->userProducer);

		$this->assertTrue(str_contains(new DistributionUi()->getHeld($dataProducer->eProducer, $dataProducer->eDistributionNext, $dataProducer->cDistributionCanceled, $dataProducer->months, $dataProducer->cDistributionDesignable, $dataProducer->cDistributionAdded), '/amap/index:heldDeck'), 'témoin : le producteur ouvre ses dates dans la fiche d\'une date');

	}

	public function testTheSheetLeadsBackToTheProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);
		$actors = $this->actors($eProducer);

		$back = '<a href="/ferme/'.$this->amap.'/producteurs"';

		foreach(self::COLLECTIVE as $actor) {

			$this->connect($actors[$actor]);

			$html = $this->header('ferme/'.$this->amap.'/producteurs/'.$eProducer['id']);

			$this->assertEquals(1, substr_count($html, $back), 'le '.$actor.' revient à la liste des producteurs depuis la fiche');

		}

	}

	/**
	 * La tête de la fiche, son retour et sa roue, sur ce que sa page prépare. Pas par
	 * `renderView()` : la vue des producteurs et celle des contrats déclarent toutes deux une vue
	 * `archive`, et la seconde qu'un même lancement charge lève sur le doublon.
	 */
	private function header(string $path): string {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path, [], 'GET'));

		return new ProducerUi()->getSheetHeader($data->eProducer);

	}

	/**
	 * Les jours d'un calendrier par mois, chacun nommé par son état et sa distribution.
	 *
	 * @return array<string, string[]>
	 */
	private function calendar(array $months): array {

		$calendar = [];

		foreach($months as $sheet) {

			$calendar[$sheet['month']] = [];

			foreach($sheet['days'] as $day => $eDistribution) {
				if($eDistribution->notEmpty()) {
					$calendar[$sheet['month']][] = ($eDistribution['status'] === Distribution::CANCELED ? 'annulée ' : 'tenue ').$day.' '.$eDistribution['id'];
				}
			}

		}

		return $calendar;

	}

	/** Le rattachement que la page de la fiche prépare, ses contrats et leur total posés. */
	private function sheet(string $path): Producer {

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction($path, [], 'GET'))->eProducer;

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

		$eUserReferent = $this->createUser('zztest.cote.referent@example.org', 'Référent');
		$eUserReferentOther = $this->createUser('zztest.cote.voisin@example.org', 'Voisin');
		$eUserAdherent = $this->createUser('zztest.cote.adherent@example.org', 'Adhérent');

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

	/** Un brouillon préparé par la personne passée, par le chemin du Lib. */
	private function draft(Producer $eProducer, int $user): Contract {

		$this->connect($user);

		return $this->contract($eProducer, \Clock::date(), date('Y-m-d', strtotime(\Clock::date().' + 3 months')));

	}

	/** Le dernier contrat écrit sur le rattachement. */
	private function last(Producer $eProducer): Contract {

		return Contract::model()
			->select(['id'])
			->whereProducer($eProducer)
			->sort(['id' => SORT_DESC])
			->get();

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
