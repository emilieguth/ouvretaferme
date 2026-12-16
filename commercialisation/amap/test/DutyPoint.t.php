<?php
namespace amap;

/**
 * G11-11 : chaque point de retrait déclare ses postes de permanence (piste B, arbitrage du
 * 14/10).
 *
 * Ce qui s'y prouve :
 * 1. une AMAP d'un seul point ne voit rien changer : réglages sans cadre ni point, planning sans
 *    bande, « Mes permanences » sans intertitre ni lieu dans la carte, liste du collectif sans point ;
 * 2. un poste posé sans point, et une ligne de la liste écrite avant le lot, se rangent au premier
 *    point, à l'écran comme au report, qui garde le poste et ses inscrits ;
 * 3. un poste change de point en quittant un cadre pour un autre : le report le retire du premier
 *    point et le pose au second. Un point posté qui n'est pas celui de l'AMAP est refusé ;
 * 4. l'inscrit lit où et à quelle heure se présenter, puis les postes ouverts de son point d'abord,
 *    ceux des autres points ensuite, chacun sous son intertitre ;
 * 5. le panneau d'ajout d'un poste garde le point de sa bande et refuse un point forgé, et la porte
 *    de l'accueil, le rappel par courriel et la feuille de distribution reçoivent le point du poste ;
 * 6. une date dont le créneau diffère de celui qu'annonce l'intertitre de son point le redit ;
 * 7. renommer le poste d'un point ne renomme pas celui du même nom à l'autre point, et un formulaire
 *    ouvert avant qu'un autre membre du bureau n'ajoute, ne renomme, ne déplace une ligne ou n'en change
 *    l'effectif, à un point ou aux deux, est refusé, et celui que rend l'enregistrement enregistre de
 *    nouveau sans rechargement.
 *
 * Les écrans s'y jugent sur la donnée que leur page prépare, le courriel seul sur son texte, qui part
 * chez l'adhérent.
 *
 * Lancement : dev/test package=amap file=DutyPoint
 */
class DutyPointTest extends SubscriptionFixtureTest {

	public function testASinglePointAmapSeesNothingChange(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->solePoint($this->getStructure($this->amap));

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->slot($ePoint, '18:00:00', '20:00:00');
		$this->duties($eStructureAmap);

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateDuties', [
			'amap' => $eStructureAmap['id'],
			'fingerprint' => $this->opened($eStructureAmap),
			'name' => [0 => 'zzTest Accueil'],
			'places' => [0 => 2],
			'report' => 1
		]), 'la liste d\'un seul point s\'enregistre sans point posté');

		$this->assertEquals([['name' => 'zzTest Accueil', 'places' => 2, 'point' => NULL]], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructureAmap), DutyLib::getPoints($eStructureAmap)), 'ses lignes ne portent pas de point');

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {
			$this->assertTrue($cDuty->first()['point']->empty(), 'le report ne pose de point sur aucun poste');
		}

		$this->assertEquals(1, $this->settingsData($eStructureAmap)->cPointDuty->count(), 'les réglages n\'ont qu\'un groupe de postes, donc aucun cadre par point');

		foreach($this->dutyData($eStructureAmap)->cDistribution as $eDistributionScreen) {
			$this->assertEquals(1, $eDistributionScreen['cPointDuty']->count(), 'le planning n\'a qu\'un groupe de postes par date, donc aucune bande par point');
		}

		$eCustomer = $this->customer($eStructureAmap, 'Lison', $this->getUser($this->userEmployee));
		$this->engageSelf($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->signup($this->nth($cDistribution, 0), $eCustomer);

		$data = $this->volunteerData($eStructureAmap);

		$this->assertEquals('zzTest Accueil', $data->eVolunteerNext['duty']['name'], 'la carte porte le poste');
		$this->assertTrue($data->eVolunteerNext['duty']['ePoint']->empty(), 'sans point à nommer, l\'AMAP n\'en a qu\'un');
		$this->assertTrue($data->cPointOpen->empty(), 'la liste ouverte reste rangée par date, sans groupe par point');

	}

	public function testPostsWithoutPointGoToTheFirstPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		$cPoint = DutyLib::getPoints($eStructureAmap);
		$ePointFirst = $cPoint->first();
		$ePointOther = $ePointFirst->is($ePoint) ? $ePointHall : $ePoint;

		$eDistribution = $this->nth($cDistribution, 0);

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest Accueil',
			'places' => 2
		]);

		// Sans `build()` : le poste est celui qu'une AMAP avait posé avant que les postes ne portent de
		// point, et le test veut exactement cet état.
		DutyLib::create($eDuty);

		$eCustomer = $this->customer($eStructureAmap, 'Inès');
		$this->signup($eDistribution, $eCustomer);

		$eDistributionPlanning = DutyLib::getPlanning(DistributionLib::getByAmap($eStructureAmap))[$eDistribution['id']];

		$this->assertEquals([$eDuty['id']], $eDistributionPlanning['cPointDuty'][$ePointFirst['id']]['cDuty']->getIds(), 'le poste sans point se range au premier point du planning');
		$this->assertEquals([], $eDistributionPlanning['cPointDuty'][$ePointOther['id']]['cDuty']->getIds(), 'et pas au second');
		$this->assertEquals([], $eDistributionPlanning['dutyColumns'], 'la date de deux points range ses postes sous ses points, pas sous les colonnes de la grille');

		// Sans `build()` : la liste telle qu'elle était écrite avant le lot, sans la clé `point`, que la
		// colonne JSON n'a pas reprise.
		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['duties'] = [['name' => 'zzTest Accueil', 'places' => 2]];
		ConfigurationLib::update($eConfiguration, ['duties']);

		$this->forgetSeed();

		$cPointDuty = $this->settingsData($eStructureAmap)->cPointDuty;

		$this->assertEquals([$ePointFirst['id'], $ePointOther['id']], $cPointDuty->getIds(), 'les réglages ont un groupe par point, dans l\'ordre de la saison');
		$this->assertEquals(['zzTest Accueil'], array_column($cPointDuty[$ePointFirst['id']]['duties'], 'name'), 'la ligne sans point s\'ouvre dans le groupe du premier point');
		$this->assertEquals([], $cPointDuty[$ePointOther['id']]['duties'], 'et pas dans celui du second');

		DutyLib::synchronizeUpcoming(new \Collection([$eDistribution['id'] => DistributionLib::getById($eDistribution['id'])]), DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructureAmap), DutyLib::getPoints($eStructureAmap)));

		$cDuty = DutyLib::getByDistribution($eDistribution);

		$this->assertEquals([$eDuty['id']], $cDuty->getIds(), 'le report garde le poste sans point, au lieu de le remplacer');
		$this->assertEquals(1, VolunteerLib::countByDuty($eDuty), 'et son inscrit');

		DutyLib::synchronizeUpcoming(new \Collection([$eDistribution['id'] => DistributionLib::getById($eDistribution['id'])]), [
			['name' => 'zzTest Accueil', 'places' => 2, 'point' => $ePointFirst['id']]
		]);

		$cDuty = DutyLib::getByDistribution($eDistribution);

		$this->assertEquals([$eDuty['id']], $cDuty->getIds(), 'la ligne du premier point retrouve le poste sans point');
		$this->assertEquals($ePointFirst['id'], $cDuty->first()['point']['id'], 'qui en prend le point');
		$this->assertEquals(1, VolunteerLib::countByDuty($eDuty), 'sans perdre son inscrit');

		// Sans `build()`, qui refuserait ce point : la ligne est celle d'un point que l'AMAP a retiré
		// depuis, et que la liste enregistrée garde.
		$eConfiguration['duties'] = [['name' => 'zzTest Accueil', 'places' => 2, 'point' => $this->foreignPoint($eStructureAmap)['id']]];
		ConfigurationLib::update($eConfiguration, ['duties']);

		$this->assertEquals([['name' => 'zzTest Accueil', 'places' => 2, 'point' => NULL]], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructureAmap), $cPoint), 'la ligne d\'un point retiré se lit sans point, au premier point de chaque date, comme les réglages la montrent');

	}

	public function testMovingAPostBetweenPoints(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		$this->connect(self::USER);

		$this->assertEquals([\ViewAction::class, NULL], $this->postList($eStructureAmap, $ePoint), 'la liste se pose au premier cadre');

		foreach($this->placed($cDistribution) as $placed) {
			$this->assertEquals(['zzTest Pesée@'.$ePoint['id']], $placed, 'chaque date porte le poste à son point');
		}

		$this->assertEquals([\ViewAction::class, NULL], $this->postList($eStructureAmap, $ePointHall), 'puis se déplace dans l\'autre');

		foreach($this->placed($cDistribution) as $placed) {
			$this->assertEquals(['zzTest Pesée@'.$ePointHall['id']], $placed, 'le report retire le poste du premier point et le pose au second');
		}

		$this->assertEquals([['name' => 'zzTest Pesée', 'places' => 1, 'point' => $ePointHall['id']]], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructureAmap), DutyLib::getPoints($eStructureAmap)), 'la liste du collectif porte le nouveau point');

		$ePointForeign = $this->foreignPoint($eStructureAmap);

		$this->assertEquals([\FailAction::class, 'Duty::point.available'], $this->postList($eStructureAmap, $ePointForeign), 'un point d\'une autre structure est refusé');

	}

	/**
	 * Le même nom à deux points est l'accueil de chacun : renommer celui d'un point ne renomme pas
	 * celui de l'autre, avec ou sans le report, et un formulaire périmé au point renommé est refusé
	 * (`DutyRenameTest` pour une AMAP d'un seul point).
	 */
	public function testRenamingAtOnePointLeavesTheOther(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		$this->connect(self::USER);

		$post = function(array $names, array $previous, bool $report, ?string $fingerprint = NULL) use($eStructureAmap, $ePoint, $ePointHall) {

			$this->forgetSeed();

			return $this->executePage('amap/configuration:doUpdateDuties', [
				'amap' => $eStructureAmap['id'],
				'fingerprint' => $fingerprint ?? $this->opened($eStructureAmap),
				'name' => $names,
				'places' => [0 => 1, 1 => 1],
				'point' => [0 => $ePoint['id'], 1 => $ePointHall['id']],
				'previous' => $previous
			] + ($report ? ['report' => 1] : []));

		};

		$this->assertEquals([\ViewAction::class, NULL], $post([0 => 'zzTest Accueil', 1 => 'zzTest Accueil'], [], TRUE), 'le même nom se pose aux deux points');

		$dutyIds = DutyLib::getByDistributions($cDistribution)->makeArray(fn(\Collection $cDuty) => $cDuty->getIds());

		$opened = $this->opened($eStructureAmap);

		$post([0 => 'zzTest Accueil du préau', 1 => 'zzTest Accueil'], [0 => 'zzTest Accueil', 1 => 'zzTest Accueil'], FALSE);

		foreach($this->placed($cDistribution) as $placed) {
			$this->assertEquals(['zzTest Accueil du préau@'.$ePoint['id'], 'zzTest Accueil@'.$ePointHall['id']], $placed, 'sans la case, seul le poste du point renommé change de nom');
		}

		// Un second onglet, ouvert avant ce renommage, renomme autrement le même poste : son ancien nom
		// est encore celui de l'autre point, mais plus celui du sien.
		$this->assertEquals([\FailAction::class, 'Duty::listChanged'], $post([0 => 'zzTest Accueil de la cour', 1 => 'zzTest Accueil'], [0 => 'zzTest Accueil', 1 => 'zzTest Accueil'], TRUE, $opened), 'un formulaire périmé est refusé, même quand l\'ancien nom reste à l\'autre point');

		foreach($this->placed($cDistribution) as $placed) {
			$this->assertEquals(['zzTest Accueil du préau@'.$ePoint['id'], 'zzTest Accueil@'.$ePointHall['id']], $placed, 'et rien n\'est écrit');
		}

		$post([0 => 'zzTest Accueil du préau', 1 => 'zzTest Accueil de la salle'], [0 => 'zzTest Accueil du préau', 1 => 'zzTest Accueil'], TRUE);

		foreach($this->placed($cDistribution) as $placed) {
			$this->assertEquals(['zzTest Accueil du préau@'.$ePoint['id'], 'zzTest Accueil de la salle@'.$ePointHall['id']], $placed, 'avec la case, celui de l\'autre point prend le sien');
		}

		$this->assertEquals($dutyIds, DutyLib::getByDistributions($cDistribution)->makeArray(fn(\Collection $cDuty) => $cDuty->getIds()), 'et aucun poste n\'est retiré ni recréé');

	}

	/**
	 * Deux onglets ouverts sur la liste de deux points : le premier ajoute une ligne, change un effectif
	 * ou renomme une ligne, à un point puis aux deux, ou déplace une ligne d'un point à l'autre, le
	 * second, resté sur la liste d'avant, enregistre le sien. Les postes de la ligne ajoutée sont ceux
	 * que le report du second retirerait.
	 */
	public function testAStaleFormIsRefusedAtOneOrBothPoints(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		$this->connect(self::USER);

		$p = $ePoint['id'];
		$h = $ePointHall['id'];

		// L'écran range les cadres dans l'ordre des points de la saison.
		$f = DutyLib::getPoints($eStructureAmap)->first()['id'];
		$o = ($f === $p) ? $h : $p;

		$this->assertEquals([\ViewAction::class, NULL], $this->postLines($eStructureAmap, [['zzTest Accueil', 1, $p], ['zzTest Accueil', 1, $h]], TRUE), 'la liste se pose aux deux points');

		$changes = [
			'une ligne ajoutée à un point' => [
				'first' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p], ['zzTest Accueil', 1, $h, 'zzTest Accueil']],
				'second' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Accueil', 2, $h, 'zzTest Accueil']]
			],
			'une ligne ajoutée aux deux points' => [
				'first' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p], ['zzTest Accueil', 1, $h, 'zzTest Accueil'], ['zzTest Rangement', 1, $h]],
				'second' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 2, $p, 'zzTest Pesée'], ['zzTest Accueil', 1, $h, 'zzTest Accueil']]
			],
			'un effectif changé à un point' => [
				'first' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 3, $h, 'zzTest Accueil'], ['zzTest Rangement', 1, $h, 'zzTest Rangement']],
				'second' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 1, $h, 'zzTest Accueil'], ['zzTest Plonge', 1, $h, 'zzTest Rangement']]
			],
			'un effectif changé aux deux points' => [
				'first' => [['zzTest Accueil', 2, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 2, $h, 'zzTest Accueil'], ['zzTest Rangement', 1, $h, 'zzTest Rangement']],
				'second' => [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 3, $h, 'zzTest Accueil'], ['zzTest Rangement', 2, $h, 'zzTest Rangement']]
			],
			'un nom changé à un point' => [
				'first' => [['zzTest Accueil du préau', 2, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 2, $h, 'zzTest Accueil'], ['zzTest Rangement', 1, $h, 'zzTest Rangement']],
				'second' => [['zzTest Accueil', 2, $p, 'zzTest Accueil'], ['zzTest Pesée', 2, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 2, $h, 'zzTest Accueil'], ['zzTest Rangement', 1, $h, 'zzTest Rangement']]
			],
			'un nom changé aux deux points' => [
				'first' => [['zzTest Accueil du préau', 2, $p, 'zzTest Accueil du préau'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement de la cour', 1, $p, 'zzTest Rangement'], ['zzTest Accueil de la salle', 2, $h, 'zzTest Accueil'], ['zzTest Rangement', 1, $h, 'zzTest Rangement']],
				'second' => [['zzTest Accueil du préau', 2, $p, 'zzTest Accueil du préau'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Rangement', 1, $p, 'zzTest Rangement'], ['zzTest Accueil', 2, $h, 'zzTest Accueil'], ['zzTest Rangement', 2, $h, 'zzTest Rangement']]
			],
			// La dernière ligne du premier cadre passe en tête du second, comme `duty.js` la déplace :
			// retirée d'un cadre, ajoutée à l'autre. Les noms et les effectifs restent dans le même ordre à
			// l'écran, seul le point change.
			'une ligne déplacée d\'un point à l\'autre' => [
				'before' => [['zzTest Accueil', 2, $f], ['zzTest Pesée', 1, $f], ['zzTest Rangement', 1, $o]],
				'first' => [['zzTest Accueil', 2, $f, 'zzTest Accueil'], ['zzTest Pesée', 1, $o], ['zzTest Rangement', 1, $o, 'zzTest Rangement']],
				'second' => [['zzTest Accueil', 2, $f, 'zzTest Accueil'], ['zzTest Pesée', 1, $f, 'zzTest Pesée'], ['zzTest Rangement', 2, $o, 'zzTest Rangement']]
			]
		];

		$eDistribution = $this->nth($cDistribution, 0);

		foreach($changes as $change => $case) {

			['first' => $first, 'second' => $second] = $case;

			// Seul le déplacement part d'une liste à lui, les autres de celle que le cas précédent a écrite.
			if(isset($case['before'])) {
				$this->assertEquals([\ViewAction::class, NULL], $this->postLines($eStructureAmap, $case['before'], TRUE), $change.', la liste de départ se pose');
			}

			$opened = $this->opened($eStructureAmap);

			$this->assertEquals([\ViewAction::class, NULL], $this->postLines($eStructureAmap, $first, TRUE), $change.', le premier onglet enregistre');

			// Un inscrit à chaque poste de la première date, ceux de la ligne ajoutée compris.
			foreach(DutyLib::getByDistribution($eDistribution) as $eDuty) {

				if(VolunteerLib::countByDuty($eDuty) === 0) {
					$eVolunteer = VolunteerLib::getNew($eDuty);
					$eVolunteer['customer'] = $this->customer($eStructureAmap, 'zzPoint '.$eDuty['id']);
					VolunteerLib::create($eVolunteer);
				}

			}

			$template = $this->template($eStructureAmap);
			$placed = $this->placed($cDistribution);
			$volunteers = DutyLib::getByDistribution($eDistribution)->makeArray(fn(Duty $eDuty) => VolunteerLib::countByDuty($eDuty));

			foreach([FALSE, TRUE] as $report) {

				$this->assertEquals([\FailAction::class, 'Duty::listChanged'], $this->postLines($eStructureAmap, $second, $report, $opened), $change.', le second onglet est refusé'.($report ? ' avec la case' : ' sans la case'));

				$this->assertEquals($template, $this->template($eStructureAmap), $change.', la liste reste celle du premier');
				$this->assertEquals($placed, $this->placed($cDistribution), $change.', les postes à venir aussi');
				$this->assertEquals($volunteers, DutyLib::getByDistribution($eDistribution)->makeArray(fn(Duty $eDuty) => VolunteerLib::countByDuty($eDuty)), $change.', et leurs inscrits');

			}

		}

		$this->assertEquals([\ViewAction::class, NULL], $this->postLines($eStructureAmap, [['zzTest Accueil du préau', 2, $p, 'zzTest Accueil du préau'], ['zzTest Accueil de la salle', 2, $h, 'zzTest Accueil de la salle']], TRUE), 'un formulaire rouvert enregistre');

	}

	/**
	 * Le formulaire rendu par l'enregistrement, à deux points, remplace celui de la page sans
	 * rechargement : son second envoi passe, avec ou sans la case.
	 */
	public function testTheSavedFormSavesAgainAtTwoPoints(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, , , $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		$this->connect(self::USER);

		$p = $ePoint['id'];
		$h = $ePointHall['id'];

		$fingerprint = $this->answered($eStructureAmap, [['zzTest Accueil', 1, $p], ['zzTest Accueil', 1, $h]], TRUE);

		$this->assertEquals([\ViewAction::class, NULL], $this->postLines($eStructureAmap, [['zzTest Accueil', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p], ['zzTest Accueil', 2, $h, 'zzTest Accueil']], FALSE, $fingerprint), 'le second envoi passe');

		$fingerprint = $this->answered($eStructureAmap, [['zzTest Accueil du préau', 1, $p, 'zzTest Accueil'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Accueil', 2, $h, 'zzTest Accueil']], FALSE);

		$this->assertEquals([\ViewAction::class, NULL], $this->postLines($eStructureAmap, [['zzTest Accueil du préau', 1, $p, 'zzTest Accueil du préau'], ['zzTest Pesée', 1, $p, 'zzTest Pesée'], ['zzTest Accueil', 2, $h, 'zzTest Accueil']], TRUE, $fingerprint), 'après un envoi sans la case aussi');

		$expected = ['zzTest Accueil du préau@'.$p, 'zzTest Pesée@'.$p, 'zzTest Accueil@'.$h];
		sort($expected);

		foreach($this->placed($cDistribution) as $placed) {
			sort($placed);
			$this->assertEquals($expected, $placed, 'et la liste de chaque envoi s\'écrit');
		}

	}

	public function testTheMemberSeesHisPointFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		// Le point de l'inscrit doit venir second dans l'ordre de la saison : sinon « d'abord » se
		// confondrait avec l'ordre des points.
		$cPoint = DutyLib::getPoints($eStructureAmap);
		[$ePointMine, $ePointOther] = $cPoint->first()->is($ePoint) ? [$ePointHall, $ePoint] : [$ePoint, $ePointHall];

		$eDistribution = $this->nth($cDistribution, 0);

		foreach([$ePointMine, $ePointOther] as $ePointDuty) {

			// Sans `build()` : les postes sont ceux que le bureau compose sur son planning.
			DutyLib::create(new Duty([
				'distribution' => $eDistribution,
				'point' => $ePointDuty,
				'name' => 'zzTest Accueil',
				'places' => 2
			]));

		}

		$eDutyHeld = new Duty([
			'distribution' => $eDistribution,
			'point' => $ePointMine,
			'name' => 'zzTest Pesée',
			'places' => 1
		]);

		DutyLib::create($eDutyHeld);

		$eCustomer = $this->customer($eStructureAmap, 'Gaëlle', $this->getUser($this->userEmployee));
		$this->engageSelf($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePointMine, $cDistribution);

		$eVolunteer = VolunteerLib::getNew($eDutyHeld);
		$eVolunteer['customer'] = $eCustomer;
		VolunteerLib::create($eVolunteer);

		$data = $this->volunteerData($eStructureAmap);

		$eDutyNext = $data->eVolunteerNext['duty'];

		$this->assertEquals($ePointMine['id'], $eDutyNext['ePoint']['id'], 'la carte porte le point où se présenter');
		$this->assertEquals($ePointMine->is($ePoint) ? ['10:00:00', '12:00:00'] : ['09:30:00', '11:30:00'], $eDutyNext['distribution']->getPointSlot($eDutyNext['ePoint']), 'et les heures de ce point');

		$this->assertEquals([$ePointMine['id'], $ePointOther['id']], $data->cPointOpen->getIds(), 'la liste ouverte range le point de l\'inscrit d\'abord, puis les autres');

	}

	public function testAnotherSlotIsRepeatedOnItsRow(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scenePoints();

		$this->duties($eStructureAmap);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionOther = $this->nth($cDistribution, 1);

		foreach([$eDistributionFirst, $eDistributionOther] as $eDistribution) {

			// Sans `build()` : les postes sont ceux que le bureau compose sur son planning.
			DutyLib::create(new Duty([
				'distribution' => $eDistribution,
				'point' => $ePoint,
				'name' => 'zzTest Accueil',
				'places' => 2
			]));

		}

		$eDistributionOther['slotStart'] = '14:00:00';
		$eDistributionOther['slotEnd'] = '16:00:00';

		// Sans `build()`, qui jugerait les heures postées : le décor veut que la seconde date pose un
		// créneau à elle, autre que celui du point que l'intertitre annonce.
		DistributionLib::update($eDistributionOther, ['slotStart', 'slotEnd']);

		$eCustomer = $this->customer($eStructureAmap, 'Gaëlle', $this->getUser($this->userEmployee));
		$this->engageSelf($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$ePointOpen = $this->volunteerData($eStructureAmap)->cPointOpen[$ePoint['id']];

		$this->assertEquals(['10:00:00', '12:00:00'], $ePointOpen['slot'], 'l\'intertitre donne les heures du point à sa première date');

		$repeated = [];

		foreach($ePointOpen['cDutyOpen'] as $eDuty) {
			$repeated[$eDuty['distribution']['id']] = $eDuty['slotRepeated'];
		}

		$this->assertEquals([$eDistributionFirst['id'] => FALSE, $eDistributionOther['id'] => TRUE], $repeated, 'seule la date qui pose un autre créneau le redit sur sa ligne');

	}

	public function testEveryScreenSaysWhereThePostIsHeld(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall] = $this->scenePoints();

		$this->duties($eStructureAmap);

		// Le poste se tient au second point de la saison : au premier, « le point du poste » se
		// confondrait avec la règle qui range un poste sans point.
		$cPoint = DutyLib::getPoints($eStructureAmap);
		$ePointHeld = $cPoint->first()->is($ePoint) ? $ePointHall : $ePoint;

		$eDistribution = $this->nth($cDistribution, 0);

		$ePointForeign = $this->foreignPoint($eStructureAmap);

		$this->assertEquals([\FailAction::class, 'Duty::point.available'], $this->executePage('amap/duty:doCreate', [
			'distribution' => $eDistribution['id'],
			'point' => $ePointForeign['id'],
			'name' => 'zzTest Accueil',
			'places' => 1
		]), 'le panneau d\'ajout refuse un point qui n\'est pas l\'un de ceux de la date');

		$action = $this->executePageAction('amap/duty:create', ['distribution' => $eDistribution['id'], 'point' => $ePointHeld['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals($ePointHeld['id'], $data->e['point']['id'], 'le panneau ouvert sous la bande d\'un point en garde le point');

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/duty:doCreate', [
			'distribution' => $eDistribution['id'],
			'point' => $ePointHeld['id'],
			'name' => 'zzTest Accueil',
			'places' => 1
		]), 'et le poste s\'y ajoute');

		$eDuty = DutyLib::getByDistribution($eDistribution)->first();

		$this->assertEquals($ePointHeld['id'], $eDuty['point']['id'], 'à ce point');

		$eCustomer = $this->customer($eStructureAmap, 'Maëlle', $this->getUser($this->userEmployee));
		$this->engageSelf($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePointHeld, $cDistribution);

		$this->signup($eDistribution, $eCustomer);

		$this->assertEquals($ePointHeld['id'], VolunteerLib::getUpcomingByCustomer($eStructureAmap, $eCustomer)->first()['duty']['ePoint']['id'], 'la porte de l\'accueil reçoit le point du poste');

		$cDistributionMail = new \Collection([$eDistribution['id'] => DistributionLib::getById($eDistribution['id'])]);
		DistributionLib::fillWithYear($cDistributionMail);
		DistributionLib::fillPoints($cDistributionMail);

		$eDutyMail = DutyLib::getByDistribution($eDistribution)->first();
		$eDutyMail['distribution'] = $cDistributionMail->first();
		DutyLib::fillPoint(new \Collection([$eDutyMail]));

		// Une configuration construite et non lue : l'en-tête du courriel ne lit que l'AMAP, entière.
		$eDutyMail['eConfiguration'] = new Configuration(['amap' => $this->getStructure($this->amap)]);
		$eDutyMail['eCustomer'] = $eCustomer;

		[, $mail] = MailUi::getDutyRemindMail($eDutyMail, new \mail\Customize());

		$this->assertTrue(str_contains($mail, encode($ePointHeld['name'])), 'le rappel de la permanence ne dit pas le point du poste');

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$action = $this->executePageAction('ferme/'.$eStructureAmap['id'].'/distributions/'.$eDistribution['id'].'/feuille', [], 'GET');
		$cPointSheet = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eDistribution['cPointSheet'];

		$ePointOther = $ePointHeld->is($ePoint) ? $ePointHall : $ePoint;

		$this->assertEquals([$eDuty['id']], $cPointSheet[$ePointHeld['id']]['cDuty']->getIds(), 'la feuille range le poste dans la section de son point');
		$this->assertEquals([], $cPointSheet[$ePointOther['id']]['cDuty']->getIds(), 'et non dans celle de l\'autre');

	}

	/* ------------------------------------------------------------------ le décor de ce fichier */

	/** Un point de retrait d'une autre structure, que rien ne relie à l'AMAP du test. */
	private function foreignPoint(\structure\Structure $eStructureAmap): \shop\Point {

		$ePointForeign = \shop\Point::model()
			->select(['id'])
			->whereStructure('!=', $eStructureAmap)
			->whereType(\shop\Point::PLACE)
			->get();

		if($ePointForeign->empty()) {
			$this->assertFail('la base de dev n\'a aucun point de retrait d\'une autre structure, dont le refus s\'éprouve ici');
		}

		return $ePointForeign;

	}

	/**
	 * Une AMAP de deux points, que chaque date porte tous deux, et deux créneaux différents. Forme de
	 * `DistributionPointsTest::scenePoints()`.
	 */
	private function scenePoints(): array {

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->solePoint($eStructureAmap);
		$ePointHall = $this->hall($eStructureAmap);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->carry($cDistribution, $ePoint, $ePointHall);

		$this->slot($ePoint, '10:00:00', '12:00:00');
		$this->slot($ePointHall, '09:30:00', '11:30:00');

		$this->connect(self::USER);

		return [$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution, $ePointHall];

	}

	/** Le second point, nommé à part à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. */
	private function hall(\structure\Structure $eStructure): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), [
			'name' => 'zzTest Halle '.uniqid(),
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	private function slot(\shop\Point $ePoint, string $slotStart, string $slotEnd): void {

		$ePoint['slotStart'] = $slotStart;
		$ePoint['slotEnd'] = $slotEnd;

		// Sans `build()`, qui jugerait les heures postées contre le type du point : le décor veut ces
		// deux créneaux exactement, et seul le rendu qui les lit est éprouvé ici.
		\shop\PointLib::update($ePoint, ['slotStart', 'slotEnd']);

	}

	/** Les permanences ouvertes, en inscription libre et sans délai. */
	private function duties(\structure\Structure $eStructureAmap): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructureAmap);
		$eConfiguration['features'] = ['duties'];
		$eConfiguration['dutyMode'] = Configuration::FREE;
		$eConfiguration['dutySignupDays'] = NULL;

		// Sans `build()` : le test pose les permanences et le mode d'inscription que le bureau choisit sur
		// ses réglages, et n'éprouve pas ces réglages.
		ConfigurationLib::update($eConfiguration, ['features', 'dutyMode', 'dutySignupDays']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, les droits liraient les
		// réglages d'avant.
		$this->forgetSeed();

	}

	/**
	 * L'adhérent qui a un compte souscrit lui-même : le bureau n'engage personne sur un contrat qui
	 * n'inscrit pas (`SubscriptionLib::prepareCreate()`, `cCustomerSubscriber`).
	 */
	private function engageSelf(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution): void {

		$this->connect($this->userEmployee);
		$this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->connect(self::USER);

	}

	/** L'adhérent inscrit au premier poste de la date. */
	private function signup(Distribution $eDistribution, \selling\Customer $eCustomer): void {

		$eVolunteer = VolunteerLib::getNew(DutyLib::getByDistribution($eDistribution)->first());
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	/**
	 * La liste d'un poste, « zzTest Pesée », postée au point donné avec son report, comme une ligne
	 * ajoutée : le formulaire change un poste de point en le retirant d'un cadre et en l'ajoutant à
	 * l'autre, sans ancien nom.
	 */
	private function postList(\structure\Structure $eStructureAmap, \shop\Point $ePoint): array {

		$this->forgetSeed();

		return $this->executePage('amap/configuration:doUpdateDuties', [
			'amap' => $eStructureAmap['id'],
			'fingerprint' => $this->opened($eStructureAmap),
			'name' => [0 => 'zzTest Pesée'],
			'places' => [0 => 1],
			'point' => [0 => $ePoint['id']],
			'report' => 1
		]);

	}

	/**
	 * La liste postée comme le formulaire de deux points la poste, une ligne par poste,
	 * `[nom, effectif, point du cadre, nom à l'ouverture]`, le dernier absent pour une ligne ajoutée. Le
	 * formulaire est ouvert à l'instant, sauf quand `$fingerprint` porte l'empreinte d'une ouverture plus
	 * ancienne (`opened()`).
	 */
	private function postLines(\structure\Structure $eStructureAmap, array $lines, bool $report, ?string $fingerprint = NULL): array {

		return $this->executePage('amap/configuration:doUpdateDuties', $this->linesInput($eStructureAmap, $lines, $report, $fingerprint));

	}

	/** Enregistre comme `postLines()` et rend l'empreinte que porte le formulaire rendu à la place de celui de la page. */
	private function answered(\structure\Structure $eStructureAmap, array $lines, bool $report): string {

		$action = $this->executePageAction('amap/configuration:doUpdateDuties', $this->linesInput($eStructureAmap, $lines, $report, NULL));

		$this->assertTrue($action instanceof \ViewAction, 'l\'enregistrement rend le formulaire');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->fingerprint;

	}

	/** L'envoi de `postLines()`. */
	private function linesInput(\structure\Structure $eStructureAmap, array $lines, bool $report, ?string $fingerprint): array {

		$input = [
			'amap' => $eStructureAmap['id'],
			'fingerprint' => $fingerprint ?? $this->opened($eStructureAmap),
			'name' => [],
			'places' => [],
			'point' => [],
			'previous' => []
		];

		if($report) {
			$input['report'] = 1;
		}

		foreach(array_values($lines) as $index => $line) {

			[$input['name'][$index], $input['places'][$index], $input['point'][$index]] = $line;

			if(isset($line[3])) {
				$input['previous'][$index] = $line[3];
			}

		}

		$this->forgetSeed();

		return $input;

	}

	/** L'empreinte que porte le formulaire ouvert à cet instant. */
	private function opened(\structure\Structure $eStructureAmap): string {

		$this->forgetSeed();

		return DutyLib::getFingerprint(ConfigurationLib::readByStructure($eStructureAmap), DutyLib::getPoints($eStructureAmap));

	}

	/** La liste du collectif telle qu'enregistrée. */
	private function template(\structure\Structure $eStructureAmap): array {

		$this->forgetSeed();

		return DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructureAmap), DutyLib::getPoints($eStructureAmap));

	}

	/** Par date, ses postes sous la forme `nom@point`. */
	private function placed(\Collection $cDistribution): array {

		$placed = [];

		foreach(DutyLib::getByDistributions($cDistribution) as $distributionId => $cDuty) {
			$placed[$distributionId] = $cDuty->makeArray(fn(Duty $eDuty) => $eDuty['name'].'@'.($eDuty['point']->empty() ? '' : $eDuty['point']['id']));
		}

		return $placed;

	}

	/** Ce que la page des réglages prépare. */
	private function settingsData(\structure\Structure $eStructure): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/configuration/permanences', [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page des réglages s\'ouvre');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Ce que le planning prépare. */
	private function dutyData(\structure\Structure $eStructure): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/permanences', [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'le planning s\'ouvre');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Ce que « Mes permanences » prépare, au nom de l'adhérent qui a un compte. */
	private function volunteerData(\structure\Structure $eStructure): \stdClass {

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$action = $this->executePageAction('amap/'.$eStructure['id'].'/permanences', [], 'GET');

		$this->connect(self::USER);

		$this->assertTrue($action instanceof \ViewAction, '« Mes permanences » s\'ouvre');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

}
?>
