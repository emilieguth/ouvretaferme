<?php
namespace quotation;

/**
 * La suppression d'une collecte par son réseau, depuis la roue de sa page ou de son rang dans le
 * tableau des collectes terminées (`community:deleteCollect` puis `community:doDeleteCollect`).
 *
 * Ce qui s'y prouve :
 * 1. la suppression ne laisse aucune ligne dans les huit tables qui portent la collecte ;
 * 2. une collecte terminée se supprime jusqu'à la veille du `Collect::DELETE_DAYS`-ième jour après sa
 *    date d'évaluation, et la page la refuse à partir de ce jour, qu'elle ait fini à sa date ou close
 *    à la main ;
 * 3. une collecte en cours se supprime toujours ;
 * 4. un membre du réseau ne supprime rien, et la collecte d'un autre réseau ne se supprime pas sous
 *    le nom de celui-ci.
 *
 * Décor : `CommunityDecorTest`. Ce que chaque méthode écrit vit dans sa transaction, annulée à la fin.
 *
 * Lancement : dev/test package=quotation file=CollectDelete
 */
class CollectDeleteTest extends CommunityDecorTest {

	/** Un réseau qui n'existe pas : `getByIdForCommunity()` n'en lit que l'identifiant. */
	const COMMUNITY_OTHER = 999513;

	/** Des identifiants qui n'existent pas : aucune des tables de la collecte ne lit plus que la clé. */
	const QUOTATION = 999611;
	const SECTION = 999612;
	const SECTOR = 999613;

	/**
	 * 1. Rien ne reste de la collecte après elle.
	 */
	public function testDeleteLeavesNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('-1 day')), TRUE, 'zzTest suppression complète');
		$eCollectKept = $this->seedCollect(date('Y-m-d', \Clock::shift('-1 day')), TRUE, 'zzTest suppression voisine');

		$eResponse = $this->seedRows($eCollect);
		$this->seedRows($eCollectKept);

		$this->assertEquals(9, array_sum($this->countRows($eCollect)), 'le décor écrit une ligne par table');

		$this->assertEquals(\RedirectAction::class, $this->callWrite($this->eUserAdmin, $eCollect), 'l\'administrateur supprime la collecte');

		$this->assertEquals(array_fill_keys(array_keys($this->countRows($eCollect)), 0), $this->countRows($eCollect), 'aucune ligne ne reste');
		$this->assertEquals(9, array_sum($this->countRows($eCollectKept)), 'la collecte voisine garde les siennes');
		$this->assertTrue(Response::model()->whereId($eResponse)->exists(), 'la réponse, qui appartient au réseau, reste');

	}

	/**
	 * 2. `Collect::DELETE_DAYS` jours après sa date d'évaluation, la collecte ne se supprime plus.
	 */
	public function testDeleteRefusedFromTheLimit(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollectRecent = $this->seedCollect(date('Y-m-d', \Clock::shift('-'.(Collect::DELETE_DAYS - 1).' days')), TRUE, 'zzTest suppression récente');
		$eCollectOld = $this->seedCollect(date('Y-m-d', \Clock::shift('-'.Collect::DELETE_DAYS.' days')), TRUE, 'zzTest suppression ancienne');

		$this->assertTrue($eCollectRecent->acceptDelete(), 'finie un jour avant la limite, elle se supprime');
		$this->assertFalse($eCollectOld->acceptDelete(), 'finie le jour de la limite, elle ne se supprime plus');

		$this->assertEquals(\NotExpectedAction::class, $this->callRead($this->eUserAdmin, $eCollectOld), 'le panneau ne s\'ouvre pas');
		$this->assertEquals(\NotExpectedAction::class, $this->callWrite($this->eUserAdmin, $eCollectOld), 'et l\'action refuse');
		$this->assertTrue(Collect::model()->whereId($eCollectOld)->exists(), 'la collecte reste');

		$this->assertEquals(\ViewAction::class, $this->callRead($this->eUserAdmin, $eCollectRecent), 'le panneau de la récente s\'ouvre');
		$this->assertEquals(\RedirectAction::class, $this->callWrite($this->eUserAdmin, $eCollectRecent), 'et elle se supprime');
		$this->assertFalse(Collect::model()->whereId($eCollectRecent)->exists(), 'la collecte est partie');

	}

	/**
	 * 2 bis. Une collecte close à la main compte ses jours depuis sa clôture, et non depuis la date
	 * de fin qu'elle n'a pas atteinte.
	 */
	public function testDeleteCountsFromTheClosure(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$today = \Clock::date();

		foreach([Collect::DELETE_DAYS - 1 => TRUE, Collect::DELETE_DAYS => FALSE] as $days => $accepted) {

			$this->setClock(date('Y-m-d', strtotime($today.' - '.$days.' days')).' 10:00:00');

			$eCollect = $this->seedCollect(date('Y-m-d', strtotime($today.' + 30 days')), TRUE, 'zzTest suppression close '.$days);

			CollectLib::close($eCollect);

			$this->setClock($today.' 10:00:00');

			$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

			$this->assertFalse($eCollect->isOpen(), 'close il y a '.$days.' jours, avant sa date de fin');
			$this->assertEquals($accepted, $eCollect->acceptDelete(), 'close il y a '.$days.' jours, elle '.($accepted ? 'se supprime' : 'ne se supprime plus'));
			$this->assertEquals($accepted ? \RedirectAction::class : \NotExpectedAction::class, $this->callWrite($this->eUserAdmin, $eCollect), 'et l\'action suit');

		}

	}

	/**
	 * 3. Une collecte en cours se supprime, comme avant la limite de `Collect::DELETE_DAYS` jours.
	 */
	public function testOpenCollectDeletes(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+3 days')), FALSE, 'zzTest suppression en cours');

		$this->assertTrue($eCollect->isOpen(), 'la collecte est en cours');
		$this->assertTrue($eCollect->acceptDelete(), 'elle se supprime');
		$this->assertEquals(\RedirectAction::class, $this->callWrite($this->eUserAdmin, $eCollect), 'par la page aussi');

	}

	/**
	 * 4. Le droit est celui des autres gestes de la collecte, et la collecte est celle du réseau.
	 */
	public function testDeleteIsBoundToTheNetwork(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('-1 day')), TRUE, 'zzTest suppression membre');

		$this->assertEquals(\NotAllowedAction::class, $this->callWrite($this->eUserMember, $eCollect), 'un membre du réseau ne supprime pas');
		$this->assertTrue(Collect::model()->whereId($eCollect)->exists(), 'la collecte reste');

		// Écrite par le Lib sans `build()`, comme le fait `seedCollect()` : le réseau n'existe pas, et
		// la route ne lit de la collecte que son réseau et son identifiant.
		$eCollectOther = new Collect([
			'community' => new \structure\Structure(['id' => self::COMMUNITY_OTHER]),
			'name' => 'zzTest suppression autre réseau',
			'endsAt' => date('Y-m-d', \Clock::shift('-1 day')),
		]);

		CollectLib::create($eCollectOther);

		$this->assertEquals(\NotExpectedAction::class, $this->callRead($this->eUserAdmin, $eCollectOther), 'l\'administrateur n\'ouvre pas le panneau de la collecte d\'un autre réseau');
		$this->assertEquals(\NotExpectedAction::class, $this->callWrite($this->eUserAdmin, $eCollectOther), 'ni ne la supprime sous le nom du sien');
		$this->assertTrue(Collect::model()->whereId($eCollectOther)->exists(), 'elle reste');

	}

	/**
	 * Une ligne dans chacune des tables qui portent la collecte, par leurs Lib et sans `build()` : ce
	 * sont des tables que le gel, l'envoi et l'ouverture écrivent sans formulaire. Rend la réponse
	 * rattachée, qui appartient au réseau et doit survivre à la collecte.
	 */
	private function seedRows(Collect $eCollect): Response {

		$eResponse = new Response([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest suppression '.$eCollect['id'],
			'email' => 'zztest.suppression'.$eCollect['id'].'@example.org',
			'legalPostcode' => '69003',
			'organic' => Response::YES,
		]);

		ResponseLib::create($eResponse);

		CollectResponseLib::answer($eCollect, $eResponse);

		CollectSectionLib::create(new CollectSection([
			'collect' => $eCollect,
			'section' => new \structure\Section(['id' => self::SECTION]),
		]));

		CollectSectorLib::create(new CollectSector([
			'collect' => $eCollect,
			'sector' => new Sector(['id' => self::SECTOR]),
		]));

		CollectStructureLib::create(new CollectStructure([
			'collect' => $eCollect,
			'structure' => $this->producers[self::NAME_PRODUCER_FIRST],
			'answeredAt' => \Clock::date(),
		]));

		CollectAreaLib::create(new CollectArea([
			'collect' => $eCollect,
			'outside' => FALSE,
			'area' => (string)$this->eStructureNetwork['id'],
			'respondents' => 1,
		]));

		CollectDailyLib::create(new CollectDaily([
			'collect' => $eCollect,
			'structure' => new \structure\Structure(),
			'response' => $eResponse,
			'quotation' => new Quotation(['id' => self::QUOTATION]),
			'type' => CollectDaily::PRIVATE,
			'level' => CollectDaily::COMMUNITY,
			'area' => (string)$this->eStructureNetwork['id'],
			'organic' => CollectDaily::YES,
			'productPrice' => 3.0,
		]));

		CollectPriceLib::create(new CollectPrice([
			'collect' => $eCollect,
			'quotation' => new Quotation(['id' => self::QUOTATION]),
			'type' => CollectPrice::PRIVATE,
			'area' => (string)$this->eStructureNetwork['id'],
			'productPrice' => 3.0,
			'productStructures' => 1,
		]));

		CommunityMailLib::create(new CommunityMail([
			'community' => $this->eStructureNetwork,
			'collect' => $eCollect,
			'type' => CommunityMail::REPORT,
			'email' => 'zztest.suppression'.$eCollect['id'].'@example.org',
			'date' => \Clock::date(),
		]));

		return $eResponse;

	}

	/**
	 * La collecte et chacune des tables de `quotation.yml` qui la portent.
	 */
	private function countRows(Collect $eCollect): array {

		return [
			'Collect' => Collect::model()->whereId($eCollect)->count(),
			'CollectArea' => CollectArea::model()->whereCollect($eCollect)->count(),
			'CollectDaily' => CollectDaily::model()->whereCollect($eCollect)->count(),
			'CollectPrice' => CollectPrice::model()->whereCollect($eCollect)->count(),
			'CollectResponse' => CollectResponse::model()->whereCollect($eCollect)->count(),
			'CollectSection' => CollectSection::model()->whereCollect($eCollect)->count(),
			'CollectSector' => CollectSector::model()->whereCollect($eCollect)->count(),
			'CollectStructure' => CollectStructure::model()->whereCollect($eCollect)->count(),
			'CommunityMail' => CommunityMail::model()->whereCollect($eCollect)->count(),
		];

	}

	private function callRead(\user\User $eUser, Collect $eCollect): string {
		return $this->callPage($eUser, 'GET', 'quotation/community:deleteCollect', $eCollect);
	}

	private function callWrite(\user\User $eUser, Collect $eCollect): string {
		return $this->callPage($eUser, 'POST', 'quotation/community:doDeleteCollect', $eCollect);
	}

	/**
	 * Le panneau ou l'action joués comme leur requête, sous le nom du réseau du décor, par le lecteur
	 * donné, forme de `CommunityInviteTest::callPage()`. Rend la classe de l'action levée.
	 */
	private function callPage(\user\User $eUser, string $method, string $page, Collect $eCollect): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		$input = ['id' => $this->eStructureNetwork['id'], 'collect' => $eCollect['id']];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'GET') ? [$input, [], $input] : [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($this->eUserInitial);
			$this->forgetMemoization();
		}

	}

}
?>
