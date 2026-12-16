<?php
namespace quotation;

/**
 * Les prix d'une collecte : aucun tant qu'elle est ouverte, calculés puis gelés une fois terminée.
 *
 * Ce qui s'y prouve :
 * 1. une collecte close avant terme se valorise au jour de sa clôture, et non à son échéance,
 *    à venir et dont aucune agrégation n'a jamais produit le détail ;
 * 2. le périmètre borne la série, une réponse hors département n'y entrant pas ;
 * 3. le seuil du réseau se re-vérifie dans le périmètre, et une cotation qui retombe dessous ne
 *    publie rien ;
 * 4. le gel écrit ce que le calcul vient de rendre, et se relit dans la même forme ;
 * 5. une collecte ouverte ne calcule, ne prépare et ne livre aucun prix, quelle que soit la porte.
 *
 * Décor : `CommunityDecorTest`, plus les réponses sans compte que chaque méthode sème dans sa
 * transaction. Ce sont elles et non des fermes qui portent la série : une ferme se crée par
 * `StructureLib::create()`, qui émet un `CREATE DATABASE` et valide donc la transaction.
 *
 * ⚠️ **Le détail par structure se sème à la main.** `ReferenceLib::compute()` rejouerait l'arrêté
 * de toute la base, que vingt fenêtres partagent. Les lignes de `ReferenceDaily` s'écrivent donc
 * par leur Crud : le produit les écrit lui aussi par insertion de collection et jamais par
 * `build()`, qui n'a ici aucun `$_POST` à valider.
 *
 * La cotation est une cotation de base active et en saison, la seule que le calcul retient. La base de
 * dev la porte, et sinon elle se pose dans la transaction (`QuotationBaseFixture`).
 *
 * Lancement : dev/test package=quotation file=CollectPrice
 */
class CollectPriceTest extends CommunityDecorTest {

	const EMAIL_PREFIX = 'zztest.prixcollecte';

	/** Le code postal des réponses semées, et le département qu'il donne. */
	const POSTCODE = '69003';
	const DEPARTMENT = '69';

	/** Un département que le code postal ci-dessus ne peut pas rendre. */
	const DEPARTMENT_OTHER = '24';

	/**
	 * Le seuil du réseau du décor, qu'il tient de la valeur par défaut du schéma et que le calcul
	 * relit à chaque appel. Le test sème autour de lui, il ne le repose pas.
	 */
	private function getMinimum(): int {

		$eCommunity = \structure\CommunityLib::getByStructure($this->eStructureNetwork);

		return $eCommunity['quotationMinimum'];

	}

	/**
	 * La liste des groupes aux relevés actifs est mémoïsée dans le processus, et le seuil s'y
	 * lit : remplie avant que le décor n'existe, elle rendrait le seuil national.
	 */
	private function forgetCommunities(): void {
		ReferenceLib::forgetCommunities();
	}

	/**
	 * Une cotation active du référentiel, en saison ce mois-ci : hors saison, `getByDate()` la
	 * retire de la liste avant tout calcul, et le test mesurerait le calendrier.
	 */
	private function getQuotation(): Quotation {

		return $this->getQuotationBaseInSeason((int)\Clock::format('n'));

	}

	/**
	 * Des réponses sans compte rattachées au réseau, avec leur pays : sans lui, aucune ne porte de
	 * département et le périmètre ne peut pas se mesurer.
	 */
	private function seedResponses(int $count, string $postcode = self::POSTCODE): \Collection {

		$cResponse = new \Collection();
		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();

		for($rank = 1; $rank <= $count; $rank++) {

			// `build()` ne vaut que pour un formulaire : le décor veut exactement ces valeurs.
			$eResponse = new Response([
				'community' => $this->eStructureNetwork,
				'name' => 'zzTest prix collecte '.$rank,
				'email' => self::EMAIL_PREFIX.'.'.$rank.'@example.org',
				'legalPostcode' => $postcode,
				'legalCountry' => $eCountry,
				'organic' => Response::YES,
			]);

			ResponseLib::create($eResponse);

			$cResponse[$eResponse['id']] = $eResponse;

		}

		return $cResponse;

	}

	/**
	 * Le détail d'un jour pour ces réponses, un prix par réponse, sur le niveau et la zone que le
	 * calcul d'une collecte interroge.
	 */
	private function seedDaily(Quotation $eQuotation, \Collection $cResponse, string $date, array $prices, string $type = Reference::PRIVATE, ?string $department = NULL, string $organic = ReferenceDaily::YES): void {

		$areas = [Reference::COMMUNITY => (string)$this->eStructureNetwork['id']];

		// L'agrégation écrit une ligne par niveau : le réseau, et le département du réseau que
		// le code postal de la réponse désigne.
		if($department !== NULL) {
			$areas[Reference::COMMUNITY_DEPARTMENT] = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], $department);
		}

		$rank = 0;

		foreach($cResponse as $eResponse) {

			foreach($areas as $level => $area) {

				// `build()` ne vaut que pour un formulaire : cette table s'écrit par insertion de
				// collection dans le produit aussi, et le XOR des deux porteurs est tenu ici.
				ReferenceDailyLib::create(new ReferenceDaily([
					'date' => $date,
					'structure' => new \structure\Structure(),
					'response' => $eResponse,
					'quotation' => $eQuotation,
					'type' => $type,
					'level' => $level,
					'area' => $area,
					'organic' => $organic,
					'membership' => FALSE,
					'active' => FALSE,
					'productPrice' => $prices[$rank % count($prices)],
				]));

			}

			$rank++;

		}

	}

	/**
	 * Ce que le gel fait avant de calculer, sans passer par lui : il copie les réponses que le
	 * périmètre retient et pose les réglages du réseau. Une copie déjà faite est d'abord retirée,
	 * pour qu'un périmètre changé ou une réponse semée depuis se relisent.
	 */
	private function copyAnswers(Collect $eCollect): void {

		CollectDailyLib::deleteByCollect($eCollect);
		CollectDailyLib::freezeCollect($eCollect, ReferenceLib::getCollectRows($eCollect));

		CollectLib::applyCommunitySettings($eCollect, \structure\CommunityLib::getByStructure($this->eStructureNetwork));

	}

	private function getGrid(Collect $eCollect): array {

		$this->copyAnswers($eCollect);

		return ReferenceLib::getGridByCollect($eCollect, CommunityLib::getExclusions($this->eStructureNetwork), FALSE);

	}

	/** Les prix du réseau, tous modes de production confondus. */
	private function getPrices(Collect $eCollect): \Collection {
		return $this->getGrid($eCollect)[(string)$this->eStructureNetwork['id']][Reference::ALL] ?? new \Collection();
	}

	/**
	 * Une collecte ouverte dont l'échéance est à trente jours : c'est le cas courant.
	 */
	private function seedOpenCollect(string $name = 'zzTest collecte prix'): Collect {
		return $this->seedCollect(new \DateTime(\Clock::date())->modify('+30 day')->format('Y-m-d'), TRUE, $name);
	}

	/**
	 * La même, close ce jour : c'est celle qui distingue le jour de la clôture de l'échéance.
	 */
	private function seedClosedCollect(string $name = 'zzTest collecte prix'): Collect {

		$eCollect = $this->seedOpenCollect($name);

		CollectLib::close($eCollect);

		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

	}

	public function testClosedCollectValuesOnItsDay(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		$eQuotation = $this->getQuotation();

		$cResponse = $this->seedResponses($this->getMinimum());

		$this->seedDaily($eQuotation, $cResponse, \Clock::date(), [3.0]);

		$eCollect = $this->seedClosedCollect();

		$cPrice = $this->getPrices($eCollect);

		$this->assertTrue($cPrice->offsetExists($eQuotation['id']), 'une collecte close lit le détail du jour de sa clôture, pas celui de son échéance, qui n\'existe pas encore');
		$this->assertEquals($cResponse->count(), $cPrice[$eQuotation['id']]['resultPrivate']['n'], 'et compte toutes les réponses de son périmètre');
		$this->assertEquals(3.0, $cPrice[$eQuotation['id']]['resultPrivate']['price'], 'au prix qu\'elles ont renseigné');
		$this->assertEquals(NULL, $cPrice[$eQuotation['id']]['resultPro'], 'le second circuit restant vide, aucune réponse ne l\'ayant renseigné');

		// La preuve que la mesure sait distinguer : le même détail posé à l'échéance ne rend rien.
		$eQuotationOther = $eQuotation;
		$cResponseFuture = $this->seedResponses($this->getMinimum(), '69004');
		$this->seedDaily($eQuotationOther, $cResponseFuture, $eCollect['endsAt'], [9.0]);

		$cPriceAgain = $this->getPrices($eCollect);

		$this->assertEquals(3.0, $cPriceAgain[$eQuotationOther['id']]['resultPrivate']['price'], 'et le détail posé à l\'échéance ne pèse pas, le jour n\'étant pas arrivé');

	}

	public function testScopeBoundsTheSeries(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		$eQuotation = $this->getQuotation();

		$cResponse = $this->seedResponses($this->getMinimum());

		$this->seedDaily($eQuotation, $cResponse, \Clock::date(), [3.0]);

		$eCollect = $this->seedClosedCollect();

		$this->assertTrue($this->getPrices($eCollect)->offsetExists($eQuotation['id']), 'sans périmètre, toutes les réponses pèsent');

		$eCollect['departments'] = [self::DEPARTMENT_OTHER];

		$this->assertFalse($this->getPrices($eCollect)->offsetExists($eQuotation['id']), 'bornée à un autre département, la collecte ne trouve plus personne');

		$eCollect['departments'] = [self::DEPARTMENT];

		$this->assertTrue($this->getPrices($eCollect)->offsetExists($eQuotation['id']), 'bornée au leur, elle les retrouve');

	}

	public function testMinimumAppliesInScope(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		$eQuotation = $this->getQuotation();

		$minimum = $this->getMinimum();

		$cResponse = $this->seedResponses($minimum - 1);

		$this->seedDaily($eQuotation, $cResponse, \Clock::date(), [3.0]);

		$eCollect = $this->seedClosedCollect();

		$this->assertFalse($this->getPrices($eCollect)->offsetExists($eQuotation['id']), 'une réponse de moins que le seuil du réseau ne publie rien');

		$this->seedDaily($eQuotation, $this->seedResponses(1, '69005'), \Clock::date(), [3.0]);

		$this->assertTrue($this->getPrices($eCollect)->offsetExists($eQuotation['id']), 'et le seuil atteint publie');

	}

	public function testFreezeKeepsTheShape(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		$eQuotation = $this->getQuotation();

		$cResponse = $this->seedResponses($this->getMinimum());

		$this->seedDaily($eQuotation, $cResponse, \Clock::date(), [3.0]);

		$eCollect = $this->seedClosedCollect();

		$cPrice = $this->getPrices($eCollect);

		CollectPriceLib::freezeCollect($eCollect, [(string)$this->eStructureNetwork['id'] => [Reference::ALL => $cPrice]], FALSE);

		$cCollectPriceFrozen = CollectPriceLib::getByCollect($eCollect, TRUE);

		$this->assertEquals($cPrice->getIds(), $cCollectPriceFrozen->getIds(), 'le gel rend les mêmes cotations que le calcul');
		$this->assertEquals($cPrice[$eQuotation['id']]['resultPrivate'], $cCollectPriceFrozen[$eQuotation['id']]['resultPrivate'], 'et la même forme sur le circuit renseigné');
		$this->assertEquals(NULL, $cCollectPriceFrozen[$eQuotation['id']]['resultPro'], 'le circuit vide restant vide');

	}

	/**
	 * Le gel garde la grille : le réseau et chacun de ses départements, tous modes confondus et
	 * par mode. Un département sous le seuil du réseau n'y entre pas, et le périmètre borne les
	 * départements comme le réseau.
	 */
	public function testGridByDepartmentAndMode(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		$eQuotation = $this->getQuotation();

		$minimum = $this->getMinimum();
		$id = $eQuotation['id'];
		$network = (string)$this->eStructureNetwork['id'];
		$rhone = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '69');
		$ain = QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], '01');

		$this->seedDaily($eQuotation, $this->seedResponses($minimum, '69003'), \Clock::date(), [3.0], department: '69', organic: ReferenceDaily::YES);
		$this->seedDaily($eQuotation, $this->seedResponses($minimum, '01000'), \Clock::date(), [5.0], department: '01', organic: ReferenceDaily::NO);
		$this->seedDaily($eQuotation, $this->seedResponses($minimum - 1, '26000'), \Clock::date(), [3.0], department: '26', organic: ReferenceDaily::YES);

		$eCollect = $this->seedClosedCollect();

		$grid = $this->getGrid($eCollect);
		$price = fn(array $grid, string $area, string $organic) => $grid[$area][$organic][$id]['resultPrivate']['price'] ?? NULL;

		$this->assertEquals($this->sorted([$network, $rhone, $ain]), $this->sorted(array_map(strval(...), array_keys($grid))), 'le réseau et ses deux départements au seuil, la Drôme sous le seuil restant dehors');
		$this->assertEquals($minimum * 3 - 1, $grid[$network][Reference::ALL][$id]['resultPrivate']['n'], 'le réseau compte toutes ses réponses, la Drôme comprise');
		$this->assertEquals([3.0, 5.0], [$price($grid, $network, Reference::YES), $price($grid, $network, Reference::NO)], 'et se calcule par mode');
		$this->assertEquals([Reference::ALL, Reference::YES], array_keys($grid[$rhone]), 'le Rhône, tout en bio, n\'a pas de case conventionnelle');
		$this->assertEquals([3.0, 3.0], [$price($grid, $rhone, Reference::ALL), $price($grid, $rhone, Reference::YES)], 'à son prix');
		$this->assertEquals([5.0, 5.0], [$price($grid, $ain, Reference::ALL), $price($grid, $ain, Reference::NO)], 'l\'Ain au sien');

		CollectPriceLib::freezeCollect($eCollect, $grid, FALSE);

		$gridFrozen = CollectPriceLib::getGridByCollect($eCollect);

		$this->assertEquals($this->sorted(array_map(strval(...), array_keys($grid))), $this->sorted(array_map(strval(...), array_keys($gridFrozen))), 'le gel garde les mêmes zones');
		$this->assertEquals([3.0, 5.0, 5.0], [$price($gridFrozen, $rhone, Reference::YES), $price($gridFrozen, $ain, Reference::NO), $price($gridFrozen, $network, Reference::NO)], 'aux mêmes prix');
		$this->assertEquals($grid[$network][Reference::ALL][$id]['resultPrivate'], CollectPriceLib::getByCollect($eCollect, TRUE)[$id]['resultPrivate'], 'et les résultats de la collecte relisent le réseau tous modes confondus');

		$eCollect['departments'] = ['01'];

		$grid = $this->getGrid($eCollect);

		$this->assertEquals($this->sorted([$network, $ain]), $this->sorted(array_map(strval(...), array_keys($grid))), 'bornée à l\'Ain, la collecte ne garde que le réseau et l\'Ain');
		$this->assertEquals([5.0, NULL], [$price($grid, $network, Reference::ALL), $price($grid, $network, Reference::YES)], 'et le réseau n\'y compte plus le Rhône');

	}

	/**
	 * Le détail du jour porte de quoi publier : si un chemin calculait encore, il rendrait un prix.
	 */
	private function seedOpenCollectWithAnswers(): array {

		$eQuotation = $this->getQuotation();

		$this->seedDaily($eQuotation, $this->seedResponses($this->getMinimum()), \Clock::date(), [3.0]);

		return [$this->seedOpenCollect(), $eQuotation];

	}

	public function testOpenCollectCalculatesNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		[$eCollect, $eQuotation] = $this->seedOpenCollectWithAnswers();

		$this->assertFalse($eCollect->acceptPrices(), 'une collecte ouverte n\'accepte aucun prix');

		$exclusions = CommunityLib::getExclusions($this->eStructureNetwork);

		foreach([
			'getCollectRows' => fn() => ReferenceLib::getCollectRows($eCollect),
			'getGridByCollect' => fn() => ReferenceLib::getGridByCollect($eCollect, $exclusions, FALSE),
			'getFreezeByCollect' => fn() => ReferenceLib::getFreezeByCollect($eCollect, $exclusions, TRUE),
		] as $method => $calculate) {

			$refused = FALSE;

			try {
				$calculate();
			} catch(\NotExpectedAction) {
				$refused = TRUE;
			}

			$this->assertTrue($refused, 'ReferenceLib::'.$method.'() refuse de lire une collecte ouverte');

		}

		$this->assertEquals(0, PdfLib::getCommunityQuotations($this->eStructureNetwork, \structure\CommunityLib::getByStructure($this->eStructureNetwork), $eCollect->getValuationDate(), PdfLib::COMMUNITY, $eCollect)->count(), 'et le document n\'y trouve aucune cotation');

	}

	public function testOpenCollectDeliversNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		[$eCollect, $eQuotation] = $this->seedOpenCollectWithAnswers();

		$pathCollect = $this->getPath().'/collecte/'.$eCollect['id'];

		$data = $this->callRoute($this->eUserAdmin, $pathCollect);

		$this->assertEquals([\CommunityAction::class, 'collect'], [$data->action, $data->reading], 'l\'administrateur ouvre la page de la collecte');
		$this->assertFalse(isset($data->cQuotation) or $data->eCollect->offsetExists('cQuotationPublished') or $data->eCollect->offsetExists('circuits'), 'qui ne prépare ni prix ni téléchargement');

		$this->assertEquals('', new CollectUi()->getReadingTabs($this->eStructureNetwork, $eCollect, 'collect', TRUE), 'la page ne mène à aucune lecture de ses prix');

		foreach(['/participants', '/tableur', '/regions', '/regions/'.QuotationSetting::COUNTRY_SPLIT] as $suffix) {

			$data = $this->callRoute($this->eUserAdmin, $pathCollect.$suffix);

			$this->assertEquals(\NotExpectedAction::class, $data->action, 'l\'adresse '.$suffix.' est refusée à l\'administrateur');
			$this->assertFalse(isset($data->eCollect['grid']), 'et n\'a rien calculé');

		}

		$data = $this->callRoute($this->eUserMember, $pathCollect);

		$this->assertEquals([\CommunityAction::class, FALSE], [$data->action, $data->manage], 'un membre ouvre la page d\'une collecte demandée');
		$this->assertFalse(isset($data->eCollect['cQuotationPublished']), 'sans aucun prix');

		foreach([
			['type' => Reference::PRIVATE],
			['type' => Reference::PRO],
			['both' => 1],
		] as $query) {

			$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/export', ['scope' => PdfLib::COMMUNITY, 'collect' => $eCollect['id']] + $query);

			$this->assertEquals(\NotExpectedAction::class, $data->action, 'l\'export à la main est refusé ('.json_encode($query).')');

		}

	}

	public function testFinishedCollectKeepsItsPrices(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$this->forgetCommunities();

		$eQuotation = $this->getQuotation();

		$this->seedDaily($eQuotation, $this->seedResponses($this->getMinimum()), \Clock::date(), [3.0]);

		$eCollect = $this->seedClosedCollect();

		$this->assertTrue($eCollect->acceptPrices(), 'une collecte terminée accepte ses prix');

		$pathCollect = $this->getPath().'/collecte/'.$eCollect['id'];

		$this->assertEquals(0, $this->callRoute($this->eUserAdmin, $pathCollect)->eCollect['cQuotationPublished']->count(), 'avant le gel de la nuit, l\'écran n\'a rien à lire');

		CollectPriceLib::freezeCollect($eCollect, [(string)$this->eStructureNetwork['id'] => [Reference::ALL => $this->getPrices($eCollect)]], FALSE);

		$data = $this->callRoute($this->eUserAdmin, $pathCollect);

		$this->assertEquals([$eQuotation['id']], $data->eCollect['cQuotationPublished']->getIds(), 'gelée, elle publie son prix');
		$this->assertEquals([PdfLib::COMMUNITY => [Reference::PRIVATE]], $data->eCollect['circuits'], 'et propose son téléchargement');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/export', ['scope' => PdfLib::COMMUNITY, 'collect' => $eCollect['id'], 'type' => Reference::PRO]);

		$this->assertEquals(\FailAction::class, $data->action, 'et l\'export passe le refus : seul un circuit sans prix ne rend rien, le document se rendant hors de la transaction');

	}

}
?>
