<?php
namespace quotation;

/**
 * La page commune d'une collecte ouverte, ouverte par le compte d'une ferme que la collecte attend.
 *
 * Ses prix comptent déjà dans la collecte : la page lui rend sa grille, préremplie de ses prix en
 * cours et bornée aux cotations de la collecte, et l'envoi les enregistre sur la ferme, par le chemin
 * de sa page de prix, sans créer de réponse sans compte qui la compterait deux fois.
 *
 * Ce que le test tient : la grille est celle de la ferme et ne reprend pas un prix périmé, l'envoi
 * écrit sur la ferme et la dit répondue, une ferme postée que la page ne résout pas pour ce compte
 * n'obtient rien, et un visiteur sans compte, comme le compte d'une ferme que la collecte n'attend
 * pas, garde la saisie sans compte.
 *
 * Le décor est celui de `ResponseRouteTest` : le réseau G3, que F1 alimente par le rattachement de
 * son administrateur. La production cotée de F1 se pose dans la transaction, et le cas qui veut F1 sans
 * elle retire dans la transaction celles que la base lui donne. La grille se pose aussi dans la
 * transaction : sept légumes et un fruit de saison toute l'année, au référentiel de Ouvretaferme
 * (`QuotationBaseFixture`), pour que la grille de F1 porte sept cotations quel que soit le mois.
 *
 * Lancement : dev/test package=quotation file=ResponseStructure
 */
class ResponseStructureTest extends ResponseRouteTest {

	/** Administrateur de F1, qui l'a rattachée à G3 en transmettant ses prix. */
	const MEMBER = 'decor.f1.admin@example.org';

	/** Administrateur de F4, que rien ne rattache à G3. */
	const OUTSIDER = 'decor.f4.admin@example.org';

	private function getFarm(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::F1);
	}

	public function setUp(): void {

		parent::setUp();

		foreach(range(1, 7) as $rank) {
			$this->createQuotationBase('zzTest légume '.$rank.' de la grille', range(1, 12), Sector::VEGETABLE);
		}

		$this->createQuotationBase('zzTest fruit de la grille', range(1, 12), Sector::FRUIT);

	}

	public function tearDown(): void {

		ResponseLib::clearPending($this->getNetwork());

		parent::tearDown();

		\structure\ProductionLib::deleteCache(new \structure\Structure(['id' => \structure\FixtureLib::F1]));
		\structure\ProductionLib::deleteCache(new \structure\Structure(['id' => \structure\FixtureLib::F2]));

		$this->forgetMemoization();

	}

	/**
	 * La production qui fait coter F1 (`Structure::acceptQuotation()`), sans laquelle la collecte ne
	 * l'attend pas.
	 */
	private function addProduction(int $structure = \structure\FixtureLib::F1): bool {

		$fw = new \FailWatch();

		$eProduction = new \structure\Production(['structure' => new \structure\Structure(['id' => $structure])]);
		$eProduction->build(\structure\ProductionLib::getPropertiesCreate(), ['fqn' => 'maraichage', 'organic' => \structure\Production::NO], new \PropertyList('create'));

		if($this->assertTrue($fw->ok(), 'l\'atelier de maraîchage se construit') === FALSE) {
			return FALSE;
		}

		\structure\ProductionLib::create($eProduction);

		$this->forgetMemoization();

		return TRUE;

	}

	/**
	 * Six prix en cours sur la grille de la collecte, par la saisie de la page de la ferme, et un prix
	 * périmé sur la septième cotation. Rend [la grille, les prix en cours, la clé du prix périmé].
	 *
	 * @return array{0: \Collection, 1: array, 2: string}
	 */
	private function addPrices(): array {

		$eStructureProducer = $this->getFarm();
		$eCollect = CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id']);

		$cQuotation = ResponseLib::getQuotationsStructure($eStructureProducer, ResponseLib::getQuotations($this->getNetwork(), new Response(), $eCollect));

		if($this->assertDecorPresent($cQuotation->count() >= 7, 'la grille de F1 sur la collecte porte au moins sept cotations') === FALSE) {
			return [$cQuotation, [], ''];
		}

		$prices = [];

		foreach($cQuotation->slice(0, 6) as $eQuotation) {
			$prices[$eQuotation['id'].'_'.Suggestion::PRIVATE] = '3.5';
		}

		SuggestionLib::updateFromInput($eStructureProducer, ['price' => $prices]);

		$eQuotationExpired = $cQuotation->slice(6, 1)->first();

		// Écrit sans build() : un prix périmé ne se saisit pas, il le devient. Le test en pose un
		// pour éprouver qu'il n'est pas repris, comme sur la page de la ferme.
		SuggestionLib::create(new Suggestion([
			'structure' => $eStructureProducer,
			'quotation' => $eQuotationExpired,
			'type' => Suggestion::PRIVATE,
			'price' => 4.0,
			'startsAt' => date('Y-m-d', \Clock::shift('-200 days')),
			'endsAt' => date('Y-m-d', \Clock::shift('-10 days')),
		]));

		$this->forgetMemoization();

		return [$cQuotation, array_map(fn(string $price) => (float)$price, $prices), $eQuotationExpired['id'].'_'.Suggestion::PRIVATE];

	}

	private function countResponses(): int {
		return Response::model()->whereCommunity($this->getNetwork())->count();
	}

	private function getOpenPrices(): array {

		$cSuggestion = Suggestion::model()
			->select(['quotation', 'type', 'price'])
			->whereStructure(\structure\FixtureLib::F1)
			->whereStartsAt('<=', \Clock::date())
			->whereEndsAt('>=', \Clock::date())
			->getCollection();

		$prices = [];

		foreach($cSuggestion as $eSuggestion) {
			$prices[$eSuggestion['quotation']['id'].'_'.$eSuggestion['type']] = (float)$eSuggestion['price'];
		}

		ksort($prices);

		return $prices;

	}

	public function testGridIsTheFarmPrefilled(): void {

		if($this->addProduction() === FALSE) {
			return;
		}

		[$cQuotation, $prices, $expired] = $this->addPrices();

		if($prices === []) {
			return;
		}

		[$action, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::MEMBER));

		if($this->assertEquals(\ViewAction::class, $action, 'la page s\'affiche') === FALSE) {
			return;
		}

		$this->assertEquals(\structure\FixtureLib::F1, $data->eStructureProducer['id'], 'la page saisit pour F1');
		$this->assertEquals($cQuotation->getIds(), $data->cQuotation->getIds(), 'la grille est celle de F1, bornée à la collecte');

		$cQuotationNetwork = ResponseLib::getQuotations($this->getNetwork(), new Response(), CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id']));

		$this->assertEquals([], array_diff($data->cQuotation->getIds(), $cQuotationNetwork->getIds()), 'aucune cotation hors de la grille de la collecte');

		ksort($prices);
		$shown = $data->prices;
		ksort($shown);

		$this->assertEquals($prices, $shown, 'les six prix en cours sont repris');
		$this->assertFalse(array_key_exists($expired, $data->prices), 'le prix périmé ne l\'est pas');
		$this->assertFalse($data->showJoin, 'aucune carte d\'adhésion');

	}

	public function testSendWritesTheFarm(): void {

		if($this->addProduction() === FALSE) {
			return;
		}

		[$cQuotation, $prices] = $this->addPrices();

		if($prices === []) {
			return;
		}

		$responses = $this->countResponses();

		$keys = array_keys($prices);

		$posted = [];

		foreach($cQuotation as $eQuotation) {
			$posted[$eQuotation['id'].'_'.Suggestion::PRIVATE] = $prices[$eQuotation['id'].'_'.Suggestion::PRIVATE] ?? '';
			$posted[$eQuotation['id'].'_'.Suggestion::PRO] = '';
		}

		// Une correction, un prix vidé, et un prix hors de la grille que la page ne doit pas écrire.
		$posted[$keys[0]] = '4.2';
		$posted[$keys[1]] = '';

		// Une cotation de base que la grille ne porte pas : de saison le seul mois suivant
		$eQuotationOutside = $this->createQuotationBase('zzTest cotation hors de la grille', [(int)\Clock::format('n') % 12 + 1]);

		$posted[$eQuotationOutside['id'].'_'.Suggestion::PRIVATE] = '9';

		[$action] = $this->callRoute('POST', $this->getPath(':doPrices'), $this->getUser(self::MEMBER), [], $this->getCollectPost() + [
			'structure' => \structure\FixtureLib::F1,
			'price' => $posted,
		]);

		$this->assertEquals(\ViewAction::class, $action, 'l\'envoi rend le message qui remplace la grille');

		$expected = $prices;
		$expected[$keys[0]] = 4.2;
		unset($expected[$keys[1]]);
		ksort($expected);

		$this->assertEquals($expected, $this->getOpenPrices(), 'les prix de F1 sont ceux de la grille, corrigé et vidé compris, et rien hors d\'elle');
		$this->assertEquals($responses, $this->countResponses(), 'aucune réponse sans compte n\'est créée');

		$eSubmission = Submission::model()
			->select(['confirmedBy'])
			->whereStructure(\structure\FixtureLib::F1)
			->whereConfirmedAt(\Clock::date())
			->whereQuotation(NULL)
			->get();

		$this->assertEquals($this->getUser(self::MEMBER)['id'], $eSubmission->empty() ? NULL : $eSubmission['confirmedBy']['id'], 'la confirmation de F1 est écrite par son administrateur');

		$cCollect = new \Collection([$this->eCollect['id'] => CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id'])]);

		CollectLib::fillAnswersUser($cCollect, CollectLib::getStructuresUser($this->getNetwork(), $this->getUser(self::MEMBER)));

		$this->assertEquals(1, $cCollect->first()['userAnswers']['answered'], 'la collecte dit F1 répondue');

		[$action, $url] = $this->callRoute('POST', $this->getPath(':doStructure'), $this->getUser(self::MEMBER), [], $this->getCollectPost());

		$this->assertEquals(\RedirectAction::class, $action, 'l\'étape de l\'identité renvoie à la grille');
		$this->assertTrue(str_contains((string)$url, 'step=prices'), 'à la grille et non à l\'identité');
		$this->assertEquals($responses, $this->countResponses(), 'toujours aucune réponse');

	}

	public function testForgedStructureDoesNothing(): void {

		if($this->addProduction() === FALSE) {
			return;
		}

		[$cQuotation, $prices] = $this->addPrices();

		if($prices === []) {
			return;
		}

		$before = $this->getOpenPrices();
		$responses = $this->countResponses();

		$posted = ['price' => [$cQuotation->first()['id'].'_'.Suggestion::PRIVATE => '7']] + $this->getCollectPost();

		foreach([
			'une ferme dont le compte n\'est pas membre' => [$this->getUser(self::MEMBER), \structure\FixtureLib::F2],
			'aucune ferme, pour un compte qui saisit pour F1' => [$this->getUser(self::MEMBER), NULL],
			'F1 postée sans compte' => [new \user\User(), \structure\FixtureLib::F1],
			'une ferme que rien ne rattache au réseau' => [$this->getUser(self::OUTSIDER), \structure\FixtureLib::F4],
		] as $case => [$eUser, $structure]) {

			[$action] = $this->callRoute('POST', $this->getPath(':doPrices'), $eUser, [], ($structure === NULL) ? $posted : $posted + ['structure' => $structure]);

			$this->assertEquals(\NotExpectedAction::class, $action, $case.' est refusée');

		}

		$this->assertEquals($before, $this->getOpenPrices(), 'aucun prix de F1 n\'a changé');
		$this->assertEquals($responses, $this->countResponses(), 'aucune réponse n\'est créée');
		$this->assertEquals([], ResponseLib::getPending($this->getNetwork()), 'aucun prix n\'attend en session');

	}

	/**
	 * Une ferme dont aucune cotation n'entre dans la grille de la collecte n'a rien à y confirmer :
	 * F1 ne suit que les légumes, la collecte ne demande que des fruits. La page ne résout pas F1,
	 * et un envoi au nom de F1 ne la dit pas répondue.
	 */
	public function testEmptyGridResolvesNoFarm(): void {

		if($this->addProduction() === FALSE) {
			return;
		}

		$this->addPrices();

		SuggestionLib::updateSectors($this->getFarm(), ['sector' => [$this->getSectorBase(Sector::VEGETABLE)['id']]]);

		$fw = new \FailWatch();

		$eCollectSector = new CollectSector(['collect' => $this->eCollect]);
		$eCollectSector->build(CollectSectorLib::getPropertiesCreate(), ['sector' => $this->getSectorBase(Sector::FRUIT)['id']]);

		if($this->assertDecorPresent($fw->ok(), 'la collecte se borne aux fruits ('.json_encode($fw->get()).')') === FALSE) {
			return;
		}

		CollectSectorLib::create($eCollectSector);

		$this->forgetMemoization();

		$eCollect = CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id']);

		if($this->assertDecorPresent(
			ResponseLib::getQuotations($this->getNetwork(), new Response(), $eCollect)->notEmpty() and
			ResponseLib::getQuotationsStructure($this->getFarm(), ResponseLib::getQuotations($this->getNetwork(), new Response(), $eCollect))->empty(),
			'la grille de la collecte porte des fruits, dont F1 ne suit aucun'
		) === FALSE) {
			return;
		}

		$responses = $this->countResponses();

		[$action, $data] = $this->callRoute('GET', $this->getPath(), $this->getUser(self::MEMBER), ['rejoindre' => 'non']);

		if($this->assertEquals(\ViewAction::class, $action, 'la page s\'affiche') === FALSE) {
			return;
		}

		$this->assertTrue($data->eStructureProducer->empty(), 'aucune ferme ne saisit sur une grille vide');
		$this->assertTrue($data->cQuotation->notEmpty(), 'la grille est celle du réseau');

		[$action] = $this->callRoute('POST', $this->getPath(':doPrices'), $this->getUser(self::MEMBER), [], $this->getCollectPost() + [
			'structure' => \structure\FixtureLib::F1,
			'price' => [],
		]);

		$this->assertEquals(\NotExpectedAction::class, $action, 'un envoi au nom de F1 est refusé');

		$this->assertFalse(Submission::model()->whereStructure(\structure\FixtureLib::F1)->whereConfirmedAt(\Clock::date())->exists(), 'aucune confirmation de F1');
		$this->assertEquals($responses, $this->countResponses(), 'aucune réponse n\'est créée');

	}

	/**
	 * Le compte de F1 rattache aussi F2, qu'il administre : la page commune vise la ferme de la carte
	 * de la collecte (`getStructureOwn()` puis `getStructureInput()`), parmi celles qui passent les
	 * portes de l'écriture.
	 */
	public function testSeveralFarms(): void {

		if($this->addProduction() === FALSE or $this->addProduction(\structure\FixtureLib::F2) === FALSE) {
			return;
		}

		$eUser = $this->getUser(self::MEMBER);
		$eStructureSecond = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		\structure\RoleLib::deleteCache($eStructureSecond);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructureSecond,
			'role' => \structure\RoleLib::getOne($eStructureSecond, 'admin'),
			'status' => \structure\Member::IN,
		]));

		$fw = new \FailWatch();

		\structure\AffiliationLib::create(new \structure\Affiliation([
			'user' => $eUser,
			'structureProducer' => $eStructureSecond,
			'structureCommunity' => $this->getNetwork(),
			'contributesQuotation' => TRUE,
		]));

		if($this->assertDecorPresent($fw->ok(), 'F2 est rattachée par le compte de F1 ('.json_encode($fw->get()).')') === FALSE) {
			return;
		}

		$this->updateConsent(\structure\FixtureLib::F2, TRUE);

		$this->forgetMemoization();

		if($this->assertDecorPresent(
			strcmp($this->getFarm()['name'], \structure\StructureLib::getById(\structure\FixtureLib::F2)['name']) < 0,
			'F1 vient avant F2 par nom'
		) === FALSE) {
			return;
		}

		$this->assertEquals([\structure\FixtureLib::F1, \structure\FixtureLib::F1], $this->getResolved($eUser), 'sans réponse, la première par nom, comme la carte');

		SubmissionLib::confirm($eStructureSecond, SuggestionLib::getByStructure($eStructureSecond));

		$this->forgetMemoization();

		$this->assertEquals([\structure\FixtureLib::F2, \structure\FixtureLib::F2], $this->getResolved($eUser), 'la ferme qui a répondu d\'abord, comme la carte');

		$this->updateConsent(\structure\FixtureLib::F2, NULL);

		$this->forgetMemoization();

		$this->assertEquals(\structure\FixtureLib::F1, $this->getResolved($eUser)[0], 'F2 sans consentement, F1 qui le donne');

		$this->updateConsent(\structure\FixtureLib::F2, TRUE);
		$this->updateConsent(\structure\FixtureLib::F1, NULL);

		$this->forgetMemoization();

		$this->assertEquals(\structure\FixtureLib::F2, $this->getResolved($eUser)[0], 'F1 sans consentement, la deuxième ferme éligible');

		[$action, $data] = $this->callRoute('GET', $this->getPath(), $eUser);

		$this->assertEquals(\structure\FixtureLib::F2, ($action === \ViewAction::class) ? $data->eStructureProducer['id'] : NULL, 'la page saisit pour F2');

	}

	/**
	 * [la ferme que résout la page commune, celle de la carte de la collecte], calculée comme
	 * `community.p.php`.
	 */
	private function getResolved(\user\User $eUser): array {

		// `manageable` est le droit du compte connecté, lu sur ses adhésions (`getStructuresUser()`).
		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$eCollect = CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id']);
		$eStructureResponse = CollectLib::getStructureResponse($this->getNetwork(), $eUser, $eCollect);

		$eCollectCard = CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id']);
		$cCollect = new \Collection([$eCollectCard['id'] => $eCollectCard]);

		CollectLib::fillAnswersUser($cCollect, CollectLib::getStructuresUser($this->getNetwork(), $eUser, $cCollect));

		$eCollectCard['eStructureOwn'] = CollectLib::getStructureOwn($eCollectCard);

		return [$eStructureResponse->empty() ? NULL : $eStructureResponse['id'], CollectLib::getStructureInput($eCollectCard)['id'] ?? NULL];

	}

	private function updateConsent(int $structure, ?bool $consent): void {

		$eStructure = new \structure\Structure(['id' => $structure, 'consentData' => $consent]);
		\structure\StructureLib::update($eStructure, ['consentData']);

	}

	/**
	 * Sans compte, comme pour le compte d'une ferme que la collecte n'attend pas, la page est celle
	 * d'aujourd'hui : la grille du réseau, puis l'identité.
	 */
	public function testAnonymousUnchanged(): void {

		// La base de dev, copie de la production, donne à F1 des productions que le décor ne pose pas. La
		// lecture passe par un cache de 24 h, vidé avant elle et par chaque retrait.
		\structure\ProductionLib::deleteCache($this->getFarm());

		foreach(\structure\ProductionLib::getByStructure($this->getFarm()) as $eProduction) {
			\structure\ProductionLib::delete($eProduction);
		}

		$this->forgetMemoization();

		$cQuotationNetwork = ResponseLib::getQuotations($this->getNetwork(), new Response(), CollectLib::getByIdForCommunity($this->getNetwork(), $this->eCollect['id']));

		foreach([
			'un visiteur sans compte' => new \user\User(),
			'F1 sans production cotée' => $this->getUser(self::MEMBER),
			'une ferme non rattachée' => $this->getUser(self::OUTSIDER),
		] as $case => $eUser) {

			[$action, $data] = $this->callRoute('GET', $this->getPath(), $eUser, ['rejoindre' => 'non']);

			if($this->assertEquals(\ViewAction::class, $action, $case.' : la page s\'affiche') === FALSE) {
				continue;
			}

			$this->assertTrue($data->eStructureProducer->empty(), $case.' : aucune ferme ne saisit');
			$this->assertEquals($cQuotationNetwork->getIds(), $data->cQuotation->getIds(), $case.' : la grille du réseau');

		}

		$minimum = max(1, min(ResponseLib::getPricesMinimum(\structure\CommunityLib::getByStructure($this->getNetwork())), $cQuotationNetwork->count() * 2));

		$posted = [];

		foreach($cQuotationNetwork->slice(0, $minimum) as $eQuotation) {
			$posted[$eQuotation['id'].'_'.Suggestion::PRIVATE] = '3';
		}

		[$action, $url] = $this->callRoute('POST', $this->getPath(':doPrices'), new \user\User(), [], $this->getCollectPost() + ['price' => $posted]);

		$this->assertEquals(\RedirectAction::class, $action, 'sans compte, l\'envoi passe à l\'étape suivante');
		$this->assertTrue(str_contains((string)$url, 'step=structure'), 'qui demande l\'identité');
		$this->assertEquals(count($posted), count(ResponseLib::getPending($this->getNetwork())), 'les prix attendent en session');

	}

}
?>
