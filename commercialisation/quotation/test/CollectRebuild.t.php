<?php
namespace quotation;

/**
 * Le relevé d'une collecte se construit au gel et se reconstruit avec ses propres réglages.
 *
 * Ce qui s'y prouve :
 * 1. le gel copie les réponses que le périmètre retient et les réglages du réseau, et une
 *    reconstruction relit cette copie, le détail du jour une fois purgé ;
 * 2. les réglages d'une collecte sont les siens : les changer ne touche pas ceux du réseau ;
 * 3. une cotation que le réseau exclut après le gel sort du relevé à la reconstruction suivante,
 *    et y revient s'il se ravise, la copie ne tenant pas compte des exclusions ;
 * 4. une collecte terminée qui attend son gel garde les réglages posés, que le gel reprend au lieu
 *    de ceux du réseau ;
 * 5. un envoi commencé ferme la reconstruction, qu'il soit fini ou interrompu, et un envoi en
 *    cours la refuse par son verrou ;
 * 6. une collecte gelée avant que ses réponses ne soient conservées ne se reconstruit pas, et son
 *    calcul est refusé ;
 * 7. des réglages incomplets sont refusés, et les deux facteurs du ratio vont ensemble.
 * 8. l'envoi du relevé efface les réponses copiées des fermes hors réseau, qui ne servaient qu'à
 *    reconstruire, garde celles du réseau, et ne touche pas une collecte qui n'est pas partie.
 * 9. une reconstruction efface et réécrit les effectifs par zone de la collecte, comme ses prix.
 *
 * Décor : `CommunityDecorTest`, plus les réponses sans compte que chaque méthode sème dans sa
 * transaction, forme de `CollectOutsideTest`.
 *
 * ⚠️ **Un refus levé dans la transaction de la reconstruction est le dernier geste d'une méthode.**
 * `rollBack()` remet la pile à zéro quel que soit l'étage (`framework/core/Module.php`) : il
 * annule aussi la transaction de la méthode, et ce qu'elle écrirait ensuite ne serait plus
 * annulé par `tearDown()`. La cotation est une cotation de base en saison au jour d'arrêt, posée
 * dans la transaction quand la base n'en porte aucune (`QuotationBaseFixture`).
 *
 * Planche « mercuriale-ajustements-releve »
 *
 * Lancement : dev/test package=quotation file=CollectRebuild
 */
class CollectRebuildTest extends CommunityDecorTest {

	const EMAIL_PREFIX = 'zztest.reconstruction';

	const NOW = '2026-06-15 10:00:00';

	/** Le jour d'arrêt des collectes du test, la veille de `NOW`. */
	const ENDS_AT = '2026-06-14';

	const POSTCODE = '69003';
	const DEPARTMENT = '69';

	private function getCommunity(): \structure\Community {
		return \structure\CommunityLib::getByStructure($this->eStructureNetwork);
	}

	private function getQuotation(): Quotation {

		return $this->getQuotationBaseInSeason((int)mb_substr(self::ENDS_AT, 5, 2));

	}

	private function start(): Quotation {

		if($this->assertSeed() === FALSE) {
			return new Quotation();
		}

		$this->setClock(self::NOW);

		ReferenceLib::forgetCommunities();

		return $this->getQuotation();

	}

	/**
	 * Des réponses sans compte du Rhône, et leur détail au réseau et à son département, aux prix
	 * donnés tour à tour.
	 */
	private function seedAnswers(Quotation $eQuotation, int $count, array $prices): void {

		$eCountry = \user\Country::model()->select(['id', 'code'])->whereCode('FR')->get();

		$areas = [
			Reference::COMMUNITY => (string)$this->eStructureNetwork['id'],
			Reference::COMMUNITY_DEPARTMENT => QuotationSetting::getCommunityArea($this->eStructureNetwork['id'], self::DEPARTMENT),
		];

		for($rank = 1; $rank <= $count; $rank++) {

			// `build()` aurait exigé un nom, une adresse et un code postal valides, ce que ces valeurs
			// sont ; le décor les pose en direct parce qu'il n'a aucun `$_POST` à valider.
			$eResponse = new Response([
				'community' => $this->eStructureNetwork,
				'name' => 'zzTest reconstruction '.$rank,
				'email' => self::EMAIL_PREFIX.'.'.$rank.'@example.org',
				'legalPostcode' => self::POSTCODE,
				'legalCountry' => $eCountry,
				'organic' => Response::YES,
			]);

			ResponseLib::create($eResponse);

			foreach($areas as $level => $area) {

				// `build()` ne vaut que pour un formulaire : cette table s'écrit par insertion de
				// collection dans le produit aussi, et le XOR des deux porteurs est tenu ici.
				ReferenceDailyLib::create(new ReferenceDaily([
					'date' => self::ENDS_AT,
					'structure' => new \structure\Structure(),
					'response' => $eResponse,
					'quotation' => $eQuotation,
					'type' => Reference::PRIVATE,
					'level' => $level,
					'area' => $area,
					'organic' => ReferenceDaily::YES,
					'membership' => FALSE,
					'active' => FALSE,
					'productPrice' => $prices[($rank - 1) % count($prices)],
				]));

			}

		}

	}

	/** Le détail du jour d'arrêt retiré, comme la purge le retire au bout de sa rétention. */
	private function purgeAnswers(Quotation $eQuotation): void {

		$cReferenceDaily = ReferenceDaily::model()
			->select(['id'])
			->whereDate(self::ENDS_AT)
			->whereQuotation($eQuotation)
			->getCollection();

		foreach($cReferenceDaily as $eReferenceDaily) {
			ReferenceDailyLib::delete($eReferenceDaily);
		}

	}

	/** Une collecte terminée la veille, bornée au département des réponses semées. */
	private function seedEndedCollect(): Collect {

		$eCollect = $this->seedCollect(self::ENDS_AT, TRUE, 'zzTest collecte reconstruite');

		// `freeze()` relit la collecte en base : son périmètre s'y écrit. Une écriture directe, la
		// collecte n'ayant pas de formulaire de périmètre une fois terminée.
		Collect::model()->update($eCollect, ['departments' => [self::DEPARTMENT]]);

		return $this->reload($eCollect);

	}

	private function reload(Collect $eCollect): Collect {
		return CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);
	}

	/**
	 * Le gel par son point d'entrée réel. Il gèle au passage toutes les collectes terminées de la
	 * dev, dans la transaction de la méthode, que `tearDown()` annule.
	 */
	private function freeze(Collect $eCollect): Collect {

		CollectLib::freeze();

		return $this->reload($eCollect);

	}

	/** Les réglages du réseau en entrée, avec ceux que la méthode change. */
	private function getInput(array $changes = []): array {

		$eCommunity = $this->getCommunity();

		return $changes + [
			'minimum' => $eCommunity['quotationMinimum'],
			'trimLow' => $eCommunity['quotationTrimLow'],
			'trimHigh' => $eCommunity['quotationTrimHigh'],
			'ratioHigh' => $eCommunity['quotationRatioHigh'],
			'ratioLow' => $eCommunity['quotationRatioLow'],
			'outside' => $eCommunity['quotationOutside'] ? '1' : '0',
		];

	}

	private function getPrice(Collect $eCollect, int $quotationId): ?array {

		$cQuotation = CollectPriceLib::getByCollect($eCollect);

		return $cQuotation->offsetExists($quotationId) ? $cQuotation[$quotationId]['resultPrivate'] : NULL;

	}

	private function countPrices(Collect $eCollect): int {
		return CollectPrice::model()->whereCollect($eCollect)->count();
	}

	public function testRebuildReadsTheKeptAnswers(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$eCommunity = $this->getCommunity();
		$minimum = $eCommunity['quotationMinimum'];
		$id = $eQuotation['id'];

		$this->seedAnswers($eQuotation, $minimum + 1, [3.0]);

		$eCollect = $this->freeze($this->seedEndedCollect());

		$this->assertTrue($eCollect->isFrozen(), 'la collecte terminée est gelée');
		$this->assertEquals(
			[$eCommunity['quotationMinimum'], $eCommunity['quotationTrimLow'], $eCommunity['quotationTrimHigh'], $eCommunity['quotationOutside']],
			[$eCollect['minimum'], $eCollect['trimLow'], $eCollect['trimHigh'], $eCollect['outside']],
			'et garde les réglages du réseau'
		);
		$this->assertTrue($eCollect['builtAt'] !== NULL and $eCollect['rebuilt'] === FALSE, 'son relevé est construit, pas encore reconstruit');
		$this->assertEquals(($minimum + 1) * 2, CollectDaily::model()->whereCollect($eCollect)->count(), 'les réponses du réseau et de son département sont copiées');
		$this->assertEquals($minimum + 1, $this->getPrice($eCollect, $id)['n'], 'et le relevé publie la cotation');

		$areasFrozen = CollectArea::model()->select('area')->whereCollect($eCollect)->sort(['area' => SORT_ASC])->getColumn('area');

		$this->assertTrue($areasFrozen !== [], 'le gel écrit l\'effectif de ses zones');

		$this->purgeAnswers($eQuotation);

		$eCollect['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollect);

		$this->assertTrue($eCollect->acceptRebuild(), 'le détail purgé, le relevé reste à régler');

		$rebuilt = CollectLib::rebuild($eCollect, $this->getInput(['minimum' => $minimum + 2]));

		$eCollect = $this->reload($eCollect);

		$this->assertTrue($rebuilt, 'gelée, la collecte se reconstruit');
		$this->assertTrue($eCollect['rebuilt'], 'et le dit');
		$this->assertEquals($minimum + 2, $eCollect['minimum'], 'avec son seuil à elle');
		$this->assertEquals(0, CollectArea::model()->whereCollect($eCollect)->count(), 'aucun prix publié, aucune zone ne reste gelée');
		$this->assertEquals(NULL, $this->getPrice($eCollect, $id), 'qui écarte la cotation, une ferme manquant');

		CollectLib::rebuild($eCollect, $this->getInput(['minimum' => $minimum]));

		$eCollect = $this->reload($eCollect);

		$this->assertEquals($minimum + 1, $this->getPrice($eCollect, $id)['n'], 'le seuil rendu, la copie la fait revenir sans le détail du jour');
		$this->assertEquals($areasFrozen, CollectArea::model()->select('area')->whereCollect($eCollect)->sort(['area' => SORT_ASC])->getColumn('area'), 'et les effectifs des mêmes zones sont réécrits, la clé unique ne levant pas');

		$result = CollectPriceLib::getByCollect($eCollect, TRUE)[$id]['resultPrivate'];

		$this->assertEquals([3.0, 3.0], [$result['lowest'], $result['highest']], 'avec ses extrêmes sans écrêtage, que la reconstruction réécrit');
		$this->assertEquals($eCommunity['quotationMinimum'], $this->getCommunity()['quotationMinimum'], 'et le réseau garde son propre seuil');

	}

	public function testRebuildAppliesTodayExclusions(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$this->seedAnswers($eQuotation, $this->getCommunity()['quotationMinimum'], [3.0]);

		$eCollect = $this->freeze($this->seedEndedCollect());

		$this->assertTrue($this->getPrice($eCollect, $eQuotation['id']) !== NULL, 'le témoin : le relevé publie la cotation');

		CommunityLib::updateExclusion($this->eStructureNetwork, ['quotation' => $eQuotation['id']], FALSE);

		$this->assertTrue($this->getPrice($eCollect, $eQuotation['id']) !== NULL, 'exclue après le gel, la cotation reste dans le relevé construit');

		CollectLib::rebuild($eCollect, $this->getInput());

		$this->assertEquals(NULL, $this->getPrice($this->reload($eCollect), $eQuotation['id']), 'et le quitte à la reconstruction');

		CommunityLib::updateExclusion($this->eStructureNetwork, ['quotation' => $eQuotation['id']], TRUE);

		CollectLib::rebuild($eCollect, $this->getInput());

		$this->assertTrue($this->getPrice($this->reload($eCollect), $eQuotation['id']) !== NULL, 'rendue, elle revient : la copie l\'avait gardée');

	}

	public function testSettingsBeforeTheFreeze(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$minimum = $this->getCommunity()['quotationMinimum'];

		$this->seedAnswers($eQuotation, $minimum, [3.0]);

		$eCollect = $this->seedEndedCollect();
		$eCollect['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollect);

		$this->assertTrue($eCollect->acceptRebuild(), 'terminée et pas encore gelée, la collecte se règle');

		$rebuilt = CollectLib::rebuild($eCollect, $this->getInput(['minimum' => $minimum + 1]));

		$this->assertFalse($rebuilt, 'sans relevé à reconstruire, seuls les réglages s\'écrivent');
		$this->assertEquals(0, $this->countPrices($eCollect), 'et aucun prix');

		$eCollect = $this->freeze($eCollect);

		$this->assertEquals($minimum + 1, $eCollect['minimum'], 'le gel garde le seuil posé, pas celui du réseau');
		$this->assertEquals(NULL, $this->getPrice($eCollect, $eQuotation['id']), 'et construit le relevé avec lui');
		$this->assertFalse($eCollect['rebuilt'], 'un relevé construit au gel n\'est pas reconstruit');

	}

	public function testStartedReportClosesTheRebuild(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$this->seedAnswers($eQuotation, $this->getCommunity()['quotationMinimum'], [3.0]);

		$eCollect = $this->freeze($this->seedEndedCollect());

		$eCollect['report'] = ['remaining' => 2, 'sent' => 1, 'sentAt' => \Clock::datetime()];

		$this->assertFalse($eCollect->acceptRebuild(), 'un envoi interrompu ferme le réglage');

		// Le message parti de l'envoi interrompu, que la reconstruction relit sous verrou : l'envoi
		// réel posterait aux fermes. `build()` ne vaut que pour un formulaire, et cette table n'en a
		// pas.
		CommunityMailLib::create(new CommunityMail([
			'community' => $this->eStructureNetwork,
			'collect' => $eCollect,
			'type' => CommunityMail::REPORT,
			'email' => self::EMAIL_PREFIX.'.parti@example.org',
			'date' => $eCollect->getValuationDate(),
		]));

		$eCollectRead = $this->reload($eCollect);
		$eCollectRead['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollectRead);

		$this->assertFalse($eCollectRead->acceptRebuild(), 'relu, l\'état d\'envoi le dit aussi');

		$this->assertFails(fn() => CollectLib::rebuild($eCollect, $this->getInput()), 'Collect::rebuildSent', 'la page lue avant l\'envoi, la reconstruction est refusée sous verrou, par un message');

	}

	public function testSentReportClosesTheRebuild(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$this->seedAnswers($eQuotation, $this->getCommunity()['quotationMinimum'], [3.0]);

		$eCollect = $this->freeze($this->seedEndedCollect());

		CollectLib::markReported($eCollect);

		$eCollect = $this->reload($eCollect);
		$eCollect['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollect);

		$this->assertFalse($eCollect->acceptRebuild(), 'un relevé parti ne se règle plus');

		$this->assertFails(fn() => CollectLib::rebuild($eCollect, $this->getInput()), 'Collect::rebuildSent', 'ni ne se reconstruit côté serveur');

	}

	public function testReportErasesTheOutsideAnswers(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$this->seedAnswers($eQuotation, $this->getCommunity()['quotationMinimum'], [3.0]);

		$eCollectSent = $this->seedEndedCollect();
		$eCollectKept = $this->seedEndedCollect();

		CollectLib::freeze();

		$eCollectSent = $this->reload($eCollectSent);
		$eCollectKept = $this->reload($eCollectKept);

		// Des réponses de fermes hors réseau copiées au gel, sans passer par le détail du jour : le
		// décor n'a pas de ferme qui partage ses prix avec la mercuriale générale.
		$outside = 3;

		foreach([$eCollectSent, $eCollectKept] as $eCollect) {

			$cReferenceDaily = new \Collection();

			for($index = 1; $index <= $outside; $index++) {
				$cReferenceDaily[] = new ReferenceDaily([
					'structure' => new \structure\Structure(),
					'response' => new Response(),
					'quotation' => $eQuotation,
					'type' => ReferenceDaily::PRIVATE,
					'level' => ReferenceDaily::DEPARTMENT,
					'area' => self::DEPARTMENT,
					'organic' => NULL,
					'active' => TRUE,
					'productPrice' => 3.0 + $index,
				]);
			}

			CollectDailyLib::freezeCollect($eCollect, $cReferenceDaily);

		}

		$countLevel = fn(Collect $eCollect, string $level) => CollectDaily::model()
			->whereCollect($eCollect)
			->whereLevel($level)
			->count();

		$network = $countLevel($eCollectSent, CollectDaily::COMMUNITY);
		$networkDepartment = $countLevel($eCollectSent, CollectDaily::COMMUNITY_DEPARTMENT);

		$this->assertTrue($network > 0 and $networkDepartment > 0, 'le gel a copié les réponses du réseau, et de son département');
		$this->assertEquals($outside, $countLevel($eCollectSent, CollectDaily::DEPARTMENT), 'et celles des fermes hors réseau');

		CollectLib::markReported($eCollectSent);

		$this->assertEquals(0, $countLevel($eCollectSent, CollectDaily::DEPARTMENT), 'le relevé parti, les réponses des fermes hors réseau sont effacées');
		$this->assertEquals([$network, $networkDepartment], [$countLevel($eCollectSent, CollectDaily::COMMUNITY), $countLevel($eCollectSent, CollectDaily::COMMUNITY_DEPARTMENT)], 'celles du réseau restent, département compris');
		$this->assertEquals($outside, $countLevel($eCollectKept, CollectDaily::DEPARTMENT), 'et une collecte qui n\'est pas partie garde les siennes');

	}

	public function testLockedRebuildIsRefused(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$this->seedAnswers($eQuotation, $this->getCommunity()['quotationMinimum'], [3.0]);

		$eCollect = $this->freeze($this->seedEndedCollect());

		$lock = 'quotation-report-'.$eCollect['id'];

		\Cache::redis()->add($lock, 1, 60);

		try {

			$this->assertFails(fn() => CollectLib::rebuild($eCollect, $this->getInput()), 'Collect::rebuildLocked', 'un envoi en cours refuse la reconstruction par son nom');
			$this->assertFalse($this->reload($eCollect)['rebuilt'], 'sans rien écrire');

		} finally {
			\Cache::redis()->delete($lock);
		}

		CollectLib::rebuild($eCollect, $this->getInput());

		$this->assertFalse(\Cache::redis()->get($lock), 'une reconstruction rend le verrou');

	}

	public function testCollectFrozenWithoutItsAnswers(): void {

		$eQuotation = $this->start();

		if($eQuotation->empty()) {
			return;
		}

		$eCollect = $this->seedEndedCollect();

		// Une collecte gelée avant que ses réponses ne soient conservées, telle que la migration
		// du 2026-11-07 la laisse : le décompte écrit, aucun réglage. Seul le gel écrit `answered`,
		// que `build()` ne connait pas.
		Collect::model()->update($eCollect, ['answered' => 3]);

		$eCollect = $this->reload($eCollect);
		$eCollect['report'] = CommunityLib::getReport($this->eStructureNetwork, $eCollect);

		$this->assertFalse($eCollect->isRebuildable(), 'sans réponses copiées, rien ne se reconstruit');
		$this->assertFalse($eCollect->acceptRebuild(), 'et les réglages ne s\'ouvrent pas');
		$this->assertRefused(fn() => ReferenceLib::getGridByCollect($eCollect, [], FALSE), 'son calcul est refusé, faute de seuil');
		$this->assertRefused(fn() => CollectLib::rebuild($eCollect, $this->getInput()), 'et la reconstruction aussi, côté serveur');

	}

	public function testIncompleteSettingsAreRefused(): void {

		if($this->start()->empty()) {
			return;
		}

		$eCollect = $this->seedEndedCollect();

		$this->assertFails(fn() => CollectLib::rebuild($eCollect, $this->getInput(['minimum' => ''])), 'Collect::minimum.required', 'un seuil vide est refusé');
		$this->assertFails(fn() => CollectLib::rebuild($eCollect, $this->getInput(['minimum' => '1'])), 'Collect::minimum.check', 'un seuil hors bornes aussi');
		$this->assertFails(fn() => CollectLib::rebuild($eCollect, $this->getInput(['ratioHigh' => '3', 'ratioLow' => ''])), 'Collect::ratioHigh.paired', 'un facteur du ratio sans l\'autre');

		$this->assertEquals(NULL, $this->reload($eCollect)['minimum'], 'et rien ne s\'écrit');

		CollectLib::rebuild($eCollect, $this->getInput(['ratioHigh' => '', 'ratioLow' => '']));

		$eCollect = $this->reload($eCollect);

		$this->assertEquals([NULL, NULL], [$eCollect['ratioHigh'], $eCollect['ratioLow']], 'les deux facteurs s\'éteignent ensemble');

	}

	private function assertRefused(\Closure $call, string $message): void {

		try {
			$call();
			$this->assertFail($message);
		} catch(\NotExpectedAction) {
			$this->assertPass();
		}

	}

	/** Forme de `CommunityReportTest::getFailName()` : le premier refus que l'action porte. */
	private function assertFails(\Closure $call, string $fail, string $message): void {

		try {
			$call();
			$this->assertFail($message);
		} catch(\FailAction $action) {
			$failWatch = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			$this->assertEquals($fail, is_string($failWatch) ? $failWatch : $failWatch->format()[0][0], $message);
		}

	}

}
?>
