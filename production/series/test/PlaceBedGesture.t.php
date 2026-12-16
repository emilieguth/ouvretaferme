<?php
namespace series;

/**
 * Vider une planche et échanger deux planches depuis le panneau d'une planche de la Liste ou du Plan
 * (`series/place:doEmptyBed`, `series/place:doSwapBed`).
 *
 * Sans série armée, les deux routes rechargeaient toute la page, et ce rechargement refermait le mode assoler
 * (lot 27 du chantier assolement-grille). Elles répondent désormais, avec ou sans série armée, par la vue
 * `doTargetAi`, qui ne redessine que les planches touchées et les cartes du bac des séries qu'elles portaient.
 *
 * Les refus portent sur ce que la route écrit : une autre structure, une planche d'une autre structure et un compte
 * sans adhésion sont refusés sans rien changer aux emplacements. Le cas nominal porte sur ce que la page prépare :
 * les planches à redessiner et les séries dont le bac relit les cartes, et rien d'autre.
 *
 * Décor : `SeriesFixtureTest`, dans la transaction de la méthode, et `decor.sans.structure@example.org`, qui n'adhère
 * à aucune structure.
 *
 * Lancement : dev/test package=series file=PlaceBedGesture
 */
class PlaceBedGestureTest extends SeriesFixtureTest {

	const EMAIL_OUTSIDER = 'decor.sans.structure@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new PlaceModel();
	}

	public function testOtherStructureIsRefused(): void {

		if($this->requireMember() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		[$eSeries, $eBed] = $this->createPlaced();

		$action = $this->runPage('series/place:doEmptyBed', [
			'structure' => $this->getStructureForeign()['id'],
			'season' => $this->getSeason(),
			'bed' => $eBed['id'],
		]);

		$this->assertFalse($action instanceof \ViewAction, 'une autre structure est refusée : '.get_class($action));
		$this->assertEquals(1, Place::model()->whereSeries($eSeries)->whereBed($eBed)->count(), 'la planche garde sa série');

	}

	public function testBedOfAnotherStructureIsRefused(): void {

		if($this->requireMember() === FALSE or $this->requireStructureForeign() === FALSE) {
			return;
		}

		[$eSeries, $eBed] = $this->createPlaced();

		$eBedForeign = $this->createBed();

		// Le témoin d'une autre structure, posé par le modèle comme les autres témoins du décor : la page peut poster
		// n'importe quel identifiant de planche, la route la borne à la structure ouverte
		\map\Bed::model()->update($eBedForeign, ['structure' => $this->getStructureForeign()]);

		// Le membre gère aussi la structure de la planche : `Bed::canWrite()` la laisse passer, et seule la borne de la
		// route à la structure ouverte refuse le geste
		$eRoleForeign = \structure\Role::model()
			->select(['id'])
			->whereStructure($this->getStructureForeign())
			->whereAdmin(TRUE)
			->get();

		if($this->assertDecorPresent($eRoleForeign->notEmpty(), 'la structure '.$this->getStructureForeign()['id'].' a un rôle d\'administrateur') === FALSE) {
			return;
		}

		// Hors build(), comme le pose InviteLib::accept()
		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getMember(),
			'structure' => $this->getStructureForeign(),
			'role' => $eRoleForeign,
			'status' => \structure\Member::IN
		]));

		\structure\MemberLib::clearCache();

		$this->assertTrue(\map\BedLib::getById($eBedForeign['id'])->canWrite(), 'le membre gère la structure de la planche');

		$action = $this->runPage('series/place:doEmptyBed', [
			'structure' => $this->eStructure['id'],
			'series' => $eSeries['id'],
			'bed' => $eBedForeign['id'],
		]);

		$this->assertFalse($action instanceof \ViewAction, 'vider une planche d\'une autre structure est refusé : '.get_class($action));

		$action = $this->runPage('series/place:doSwapBed', [
			'structure' => $this->eStructure['id'],
			'series' => $eSeries['id'],
			'bed' => $eBed['id'],
			'swap' => $eBedForeign['id'],
		]);

		$this->assertFalse($action instanceof \ViewAction, 'l\'échanger est refusé : '.get_class($action));
		$this->assertEquals(1, Place::model()->whereSeries($eSeries)->whereBed($eBed)->count(), 'la planche garde sa série');

		// L'adhésion annulée avec la transaction reste en mémoire du processus jusqu'à ce vidage
		\structure\MemberLib::clearCache();

	}

	public function testAccountWithoutMembershipIsRefused(): void {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_OUTSIDER)
			->get();

		if(
			$this->requireMember() === FALSE or
			$this->assertDecorPresent($eUser->notEmpty(), 'un compte sans adhésion') === FALSE
		) {
			return;
		}

		[$eSeries, $eBed] = $this->createPlaced();
		$eBedSwap = $this->createBed();

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		try {

			$actionEmpty = $this->runPage('series/place:doEmptyBed', [
				'structure' => $this->eStructure['id'],
				'season' => $this->getSeason(),
				'bed' => $eBed['id'],
			]);

			$actionSwap = $this->runPage('series/place:doSwapBed', [
				'structure' => $this->eStructure['id'],
				'season' => $this->getSeason(),
				'bed' => $eBed['id'],
				'swap' => $eBedSwap['id'],
			]);

		} finally {
			\user\ConnectionLib::setOnline($this->getMember());
			\structure\MemberLib::clearCache();
		}

		$this->assertTrue($actionEmpty instanceof \NotAllowedAction, 'vider est refusé par le droit : '.get_class($actionEmpty));
		$this->assertTrue($actionSwap instanceof \NotAllowedAction, 'échanger aussi : '.get_class($actionSwap));
		$this->assertEquals(1, Place::model()->whereSeries($eSeries)->whereBed($eBed)->count(), 'la planche garde sa série');

	}

	public function testEmptyWithoutArmedSeriesRedrawsTheBed(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		[$eSeries, $eBed] = $this->createPlaced();
		[$eSeriesOther] = $this->createPlaced($eBed);
		[$eSeriesUntouched, $eBedUntouched] = $this->createPlaced();

		$action = $this->runPage('series/place:doEmptyBed', [
			'structure' => $this->eStructure['id'],
			'season' => $this->getSeason(),
			'bed' => $eBed['id'],
		]);

		if($this->assertTrue($action instanceof \ViewAction, 'vider passe : '.get_class($action).' '.$action->getMessage()) === FALSE) {
			return;
		}

		$this->assertEquals(0, Place::model()->whereBed($eBed)->count(), 'la planche est vide');
		$this->assertEquals(1, Place::model()->whereSeries($eSeriesUntouched)->whereBed($eBedUntouched)->count(), 'l\'autre planche garde sa série');

		$data = $this->getData($action);

		$this->assertEquals(':doTargetAi', $this->getViewName($action), 'la réponse redessine les planches touchées, sans recharger la page');
		$this->assertEquals([$eBed['id']], $data->targetBeds, 'seule la planche vidée se redessine');
		$this->assertEquals($this->sortIds([$eSeries['id'], $eSeriesOther['id']]), $this->sortIds($data->cSeriesCards->getIds()), 'le bac relit les cartes des deux séries de la planche');
		$this->assertEquals($this->sortIds([$eSeries['id'], $eSeriesOther['id']]), $this->sortIds($this->getCardSeries($data)), 'et seulement elles');

		$this->renderView($action);

	}

	public function testSwapWithoutArmedSeriesRedrawsBothBeds(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		[$eSeries, $eBed] = $this->createPlaced();
		[$eSeriesSwap, $eBedSwap] = $this->createPlaced();
		[$eSeriesUntouched] = $this->createPlaced();

		$action = $this->runPage('series/place:doSwapBed', [
			'structure' => $this->eStructure['id'],
			'season' => $this->getSeason(),
			'bed' => $eBed['id'],
			'swap' => $eBedSwap['id'],
		]);

		if($this->assertTrue($action instanceof \ViewAction, 'échanger passe : '.get_class($action).' '.$action->getMessage()) === FALSE) {
			return;
		}

		$this->assertEquals(1, Place::model()->whereSeries($eSeries)->whereBed($eBedSwap)->count(), 'la série de la première planche passe sur la seconde');
		$this->assertEquals(1, Place::model()->whereSeries($eSeriesSwap)->whereBed($eBed)->count(), 'et inversement');

		$data = $this->getData($action);

		$this->assertEquals(':doTargetAi', $this->getViewName($action), 'la réponse redessine les planches touchées, sans recharger la page');
		$this->assertEquals([$eBed['id'], $eBedSwap['id']], $data->targetBeds, 'les deux planches se redessinent');
		$this->assertEquals($this->sortIds([$eSeries['id'], $eSeriesSwap['id']]), $this->sortIds($this->getCardSeries($data)), 'le bac relit les cartes des deux séries échangées, pas celle d\'une autre planche');
		$this->assertFalse(in_array($eSeriesUntouched['id'], $this->getCardSeries($data), TRUE), 'une série restée en place n\'est pas relue');

		$this->renderView($action);

	}

	public function testEmptyWithArmedSeriesKeepsItsCard(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		[$eSeries, $eBed] = $this->createPlaced();
		[$eSeriesArmed] = $this->createPlaced();

		$action = $this->runPage('series/place:doEmptyBed', [
			'structure' => $this->eStructure['id'],
			'series' => $eSeriesArmed['id'],
			'context' => $eSeriesArmed['id'],
			'bed' => $eBed['id'],
			'gesture' => 'empty',
		]);

		if($this->assertTrue($action instanceof \ViewAction, 'vider passe : '.get_class($action).' '.$action->getMessage()) === FALSE) {
			return;
		}

		$data = $this->getData($action);

		$this->assertEquals(':doTargetAi', $this->getViewName($action), 'avec une série armée aussi, la réponse ne redessine que la planche');
		$this->assertEquals($this->sortIds([$eSeries['id'], $eSeriesArmed['id']]), $this->sortIds($this->getCardSeries($data)), 'le bac relit la carte de la série vidée et celle de la série armée');

		$this->renderView($action);

	}

	/** Une série en planches avec sa culture, posée sur une planche neuve ou sur celle qu'on donne. */
	private function createPlaced(\map\Bed $eBed = new \map\Bed()): array {

		$eSeries = $this->createSeriesBed('Série du lot 27 '.uniqid());
		$this->createCultivation($eSeries);

		if($eBed->empty()) {
			$eBed = $this->createBed();
		}

		$this->createPlace($eSeries, $eBed, 5);

		return [$eSeries, $eBed];

	}

	/** Les séries dont le bac a relu des cultures. */
	private function getCardSeries(\stdClass $data): array {

		$series = [];

		foreach($data->ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$series[] = $eCultivation['series']['id'];
			}
		}

		return array_values(array_unique($series));

	}

	private function sortIds(array $ids): array {

		sort($ids);

		return $ids;

	}

	private function getData(\ViewAction $action): \stdClass {
		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
	}

	private function getViewName(\ViewAction $action): ?string {
		return new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);
	}

	/** La vue se rend sans erreur sur les données de l'action, ce que ni la Liste ni le bac ne vérifient autrement. */
	private function renderView(\ViewAction $action): void {

		$view = $this->getView('series/place', 'doTargetAi');
		$template = new \AjaxTemplate();
		$template->setData($this->getData($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$this->assertTrue($template->formatInstructions() !== [], 'la vue rend ses instructions');

	}

	/** Exécute la vraie page et rend ce qu'elle lève. Forme reprise de `PlaceRemove.t.php`. */
	private function runPage(string $page, array $post): \Throwable {

		// `StructureLib::load()` vérifie la connexion, dont la redirection lit `LIME_URL`, que la ligne de commande ne pose pas
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_GET = ['view' => \structure\Member::PLAN];
		$_POST = $post;
		$_REQUEST = $_GET + $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_GET = [];
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
			// Une page ouverte sur une autre structure connecte sa base : le cas suivant repart de la sienne
			\structure\StructureLib::connectDatabase($this->eStructure, migrate: FALSE);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

}
?>
