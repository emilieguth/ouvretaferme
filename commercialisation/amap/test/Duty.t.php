<?php
namespace amap;

/**
 * Les postes de permanence (lot F1) : les refus, l'écran dans ses états, la page de réglages, le report
 * facultatif sur la saison à venir (R-53) et la recopie de la liste sur une saison neuve.
 *
 * Ce qui est éprouvé ici et qui ne se lit pas dans le code :
 * 1. les trois refus d'`acceptWrite()` — fonctionnalité éteinte, distribution annulée, date passée —
 *    y compris à la **création**, que `Duty` ne coupe pas de l'héritage ;
 * 2. `canWrite()` épinglé sur le bureau, quand `canRead()` s'ouvre au référent ;
 * 3. le report, qui aligne **toutes** les distributions à venir, retraits compris, et qui est
 *    idempotent : le rejouer à l'identique n'écrit rien de plus ;
 * 4. le report est un **choix** (recette du 2026-09-21) : décoché, la liste du collectif
 *    s'enregistre et aucune date ne bouge ; la case ne se rend pas sans date à venir, et un POST qui
 *    la force malgré tout ne reporte rien ;
 * 5. `copyFromTemplate()` appelé par `createCollection()`, qui recopie la liste du collectif et non la
 *    dernière date, et seulement quand l'AMAP tient des permanences ;
 * 6. chaque refus a son message dans `AlertUi`, sans quoi il ne s'afficherait pas ;
 * 7. le refus de la liste vide, arbitré le 2026-09-21, qui ferme la porte par laquelle un report
 *    effaçait la saison entière sous un message de succès ;
 * 8. les deux gardes d'écran vide, qui ne posent plus la même question : « aucune date » d'un côté,
 *    « rien nulle part » de l'autre ;
 * 9. les deux formulaires de la page de réglages, indépendants depuis la recette du 2026-09-21 :
 *    chacun écrit ce que son titre annonce, et l'échec de l'un ne retient plus l'autre ;
 * 10. chacun ne **renvoie** que le sien — la liste remplace son seul nœud, les réglages ne renvoient
 *    aucun HTML —, sans quoi enregistrer l'un effacerait la saisie non enregistrée de l'autre ; et le
 *    compte des postes à venir est relu après le commit, sinon le formulaire renvoyé reproposerait le
 *    report coché juste après l'avoir joué.
 *
 * Le décor est celui des distributions (`DistributionFixtureTest`), une transaction par méthode.
 *
 * Lancement : dev/test package=amap file=Duty
 */
class DutyTest extends DistributionFixtureTest {

	/**
	 * La saison de ce fichier se tient à un seul point : ses postes sont ceux d'une AMAP d'un seul
	 * point, qui ne voit rien de G11-11, et la base de dev laisse sur la fixture les points d'autres
	 * recettes. Ceux d'une AMAP de plusieurs points sont éprouvés par `DutyPoint.t.php`.
	 */
	protected function season(\structure\Structure $eStructure, int $weeks = 8): \Collection {

		$this->solePoint($eStructure);

		return parent::season($eStructure, $weeks);

	}

	/** Les fonctionnalités de l'AMAP, posées sans repasser par l'interrupteur, que `FeatureTest` éprouve. */
	private function features(\structure\Structure $eStructure, array $features): Configuration {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, `acceptWrite()` lirait la
		// liste d'avant.
		$this->forgetSeed();

		return $eConfiguration;

	}

	/** Ce que la page des permanences prépare, NULL quand elle ne rend pas de vue. */
	private function dutyData(\structure\Structure $eStructure): ?\stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/permanences', [], 'GET');

		if($action instanceof \ViewAction === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** L'écran des permanences, rendu sur ce que sa page prépare (même raison que `screen()`). */
	private function dutyScreen(\structure\Structure $eStructure): string {

		$data = $this->dutyData($eStructure);

		if($data === NULL) {
			return '';
		}

		$uiDuty = new DutyUi();

		return $uiDuty->getTitle()
			.$uiDuty->getScreen($data->eStructure, $data->eConfiguration, $data->cDistribution, $data->columns, $data->summary, $data->filter, $data->seasonMissing, $data->hasDistribution, $data->seasonCreate);

	}

	/**
	 * La page de réglages, rendue sur ce que sa page prépare : c'est elle qui décide de la case. Elle
	 * est rendue par la méthode que la vue appelle : c'est là que se vérifie que chaque bouton part
	 * dans sa carte.
	 */
	private function settingsPage(\structure\Structure $eStructure): string {

		// `ConfigurationLib::getByStructure()` mémoïse par structure et la page lit par là : sans purge, la
		// liste écrite juste avant par `doUpdateDuties` ne serait pas celle que le formulaire rouvre. En
		// production chaque requête part d'un processus neuf, le test doit le rejouer.
		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/configuration/permanences', [], 'GET');

		if($action instanceof \ViewAction === FALSE) {
			return '';
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new ConfigurationUi()->getDutyPage($data->eConfiguration, $data->duties, $data->cPointDuty, $data->fingerprint, $data->cDistribution->count(), $data->upcomingDuties);

	}

	/** La page Paramètres, rendue sur ce que sa page prépare : les cartes des fonctionnalités y mènent à leurs réglages. */
	private function settingsOverview(\structure\Structure $eStructure): string {

		$this->forgetSeed();

		return $this->renderView('ferme/'.$eStructure['id'].'/configuration/fonctionnalites', 'amap/configuration', '/ferme/{id}/configuration/fonctionnalites', title: FALSE);

	}

	/**
	 * L'état de la case « Remplacer » : NULL quand elle n'est pas rendue, sinon si elle est cochée.
	 *
	 * La recherche se borne à l'input qui porte le nom : les radios de `dutyMode` portent elles aussi un
	 * `checked`, et un `str_contains()` sur le formulaire entier répondrait toujours oui.
	 */
	private function reportCheckbox(string $html): ?bool {

		if(preg_match('/<input[^>]*name="report"[^>]*>/', $html, $matches) !== 1) {
			return NULL;
		}

		return str_contains($matches[0], 'checked');

	}

	/**
	 * L'enregistrement de la liste, joué par sa chaîne de page : une ligne par poste, indexée comme la
	 * page les poste, et la case du report telle que le bureau la laisse.
	 *
	 * Ce bouton n'enregistre que la liste depuis la séparation des deux formulaires : `dutyMode` ne
	 * voyage plus avec, et un envoi sans elle passe.
	 */
	private function report(\structure\Structure $eStructure, array $lines, bool $report = TRUE): array {

		return $this->executePage('amap/configuration:doUpdateDuties', $this->reportInput($eStructure, $lines, $report));

	}

	/** Le deuxième bouton de la page : les réglages d'inscription, et rien d'autre. */
	private function signup(\structure\Structure $eStructure, string $dutyMode, string $dutySignupDays = '', string $dutiesRequired = ''): array {

		return $this->executePage('amap/configuration:doUpdateDutySettings', [
			'amap' => $eStructure['id'],
			'dutyMode' => $dutyMode,
			'dutySignupDays' => $dutySignupDays,
			'dutiesRequired' => $dutiesRequired
		]);

	}

	/**
	 * Le troisième bouton, posé par F3 : l'alerte au bureau, et rien d'autre. Le rappel aux inscrits
	 * est posté aussi, pour prouver que ce bouton ne l'écrit plus : il vit sur la page des rappels aux
	 * adhérents depuis G9-31.
	 */
	private function emails(\structure\Structure $eStructure, string $dutyRemindDays = '', string $dutyAlertDays = ''): array {

		return $this->executePage('amap/configuration:doUpdateDutyEmails', [
			'amap' => $eStructure['id'],
			'dutyRemindDays' => $dutyRemindDays,
			'dutyAlertDays' => $dutyAlertDays
		]);

	}

	/**
	 * Le même envoi, qui rend le message de succès : c'est lui qui dit si le report a eu lieu.
	 *
	 * Le message est décidé dans l'action et posé sur `$data`, la vue ne faisant que l'émettre : c'est
	 * donc bien celui que l'utilisateur verra, et non un ternaire recopié ici.
	 */
	private function reportFqn(\structure\Structure $eStructure, array $lines, bool $report = TRUE): ?string {

		$data = $this->reportData($eStructure, $lines, $report);

		return $data?->fqn;

	}

	/** Ce que l'action de la liste pose pour sa vue, ou NULL si elle n'a pas rendu de `ViewAction`. */
	private function reportData(\structure\Structure $eStructure, array $lines, bool $report = TRUE): ?\stdClass {

		$action = $this->executePageAction('amap/configuration:doUpdateDuties', $this->reportInput($eStructure, $lines, $report));

		if($action instanceof \ViewAction === FALSE) {
			return NULL;
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function reportInput(\structure\Structure $eStructure, array $lines, bool $report): array {

		// Le formulaire ouvert à l'instant, sur la liste enregistrée : les formulaires périmés sont éprouvés
		// par `DutyRenameTest` et `DutyPointTest`.
		$input = [
			'amap' => $eStructure['id'],
			'fingerprint' => DutyLib::getFingerprint(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure)),
			'name' => [],
			'places' => []
		];

		if($report) {
			$input['report'] = 1;
		}

		foreach(array_values($lines) as $index => [$name, $places]) {
			$input['name'][$index] = $name;
			$input['places'][$index] = $places;
		}

		return $input;

	}

	private function names(\Collection $cDistribution): array {

		$ccDuty = DutyLib::getByDistributions($cDistribution);

		$names = [];

		foreach($cDistribution as $eDistribution) {

			$list = [];

			foreach($ccDuty[$eDistribution['id']] as $eDuty) {
				$list[] = $eDuty['name'].':'.$eDuty['places'];
			}

			$names[$eDistribution['id']] = $list;

		}

		return $names;

	}

	public function testFeatureClosesTheScreenAndTheWrites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, []);

		$cDistribution = $this->season($eStructure);
		$eDistribution = $cDistribution->first();

		$this->assertEquals(\NotExistsAction::class, $this->executePage('ferme/'.$eStructure['id'].'/permanences', [], 'GET')[0], 'sans la fonctionnalité, l\'écran n\'existe pas');
		$this->assertEquals(\NotExistsAction::class, $this->executePage('ferme/'.$eStructure['id'].'/configuration/permanences', [], 'GET')[0], 'ni la page de réglages');

		// L'écriture en lot ne refuse pas par la même porte que la lecture : elle passe par
		// `acceptUpdateDuty()` sur la `Configuration`, que `write()` pose en `addValidate`. C'est cette
		// garde qui a remplacé celle que portait le bloc de report, et son retrait rouvrirait l'écriture
		// sur une fonctionnalité éteinte sans que rien ne le signale.
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateDuty'], $this->report($eStructure, [['zzTest Paniers', 2]]), 'et le report non plus');
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateDuty'], $this->signup($eStructure, Configuration::OFFICE), 'ni les réglages d\'inscription, que la séparation a dotés de leur propre bouton');
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateDuty'], $this->emails($eStructure, '5', '10'), 'ni les envois automatiques, troisième bouton de la même page');
		$this->assertFalse(DutyLib::getNew($eDistribution)->assertCreate(), 'et un poste neuf n\'accepte pas d\'être écrit');
		$menus = \structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap));

		$this->assertFalse(in_array('duty', $menus['amap-customer'], TRUE), 'Permanences n\'est pas au menu Adhérents');
		$this->assertFalse(str_contains($this->settingsOverview($eStructure), 'href="'.ConfigurationUi::urlDuty($eStructure).'"'), 'ni aux Paramètres');

		$this->features($eStructure, ['duties']);

		$this->assertTrue(DutyLib::getNew($eDistribution)->assertCreate(), 'la fonctionnalité allumée rouvre l\'écriture');
		$this->assertTrue($this->dutyData($eStructure) !== NULL, 'et l\'écran');
		$html = $this->settingsPage($eStructure);

		$this->assertTrue(str_contains($html, '/amap/configuration:doUpdateDuties'), 'et la page de réglages');
		$this->assertTrue(str_contains($html, '/amap/configuration:doUpdateDutySettings'), 'qui porte son deuxième formulaire');
		$this->assertTrue(str_contains($html, '/amap/configuration:doUpdateDutyEmails'), 'et le troisième, celui des envois automatiques');

		// L'entrée de menu s'affirme par sa présence et son absence, jamais par la liste entière des
		// entrées : deux d'entre elles sont facultatives, et une liste fermée rougirait chez qui a
		// allumé une fonctionnalité en dev. Même forme que `Membership.t.php:687`.
		$menus = \structure\MenuLib::getAmapGroupMenus($this->getStructure($this->amap));

		$this->assertEquals('duty', $menus['amap-customer'][array_key_last($menus['amap-customer'])], 'et Permanences ferme le menu Adhérents de la vue groupe');
		$this->assertEquals(['distribution'], $menus['amap-distribution'], 'sans entrer au menu Distributions');
		$this->assertTrue(str_contains($this->settingsOverview($eStructure), 'href="'.ConfigurationUi::urlDuty($eStructure).'"'), 'comme dans ses Paramètres, sur la carte de la fonctionnalité');

		// La place, et non la seule présence : Permanences suit les fonctionnalités et précède Cotisation, qui
		// est l'autre entrée facultative de l'AMAP. Une liste fermée rougirait chez qui a allumé une
		// fonctionnalité de plus, d'où la lecture par position.
		$categories = new \structure\MenuUi()->getCategories($this->getStructure($this->amap), 'feature');
		$position = array_search('settings-amap', $categories, TRUE);

		$this->assertEquals('settings-duty', $categories[$position + 1] ?? NULL, 'Permanences suit les fonctionnalités dans les paramètres : '.implode(', ', $categories));

	}

	public function testWriteFollowsTheDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);

		$eDistributionCanceled = $cDistribution->first();
		$eDistributionPast = $cDistribution->last();

		$eDuty = new Duty([
			'distribution' => $eDistributionCanceled,
			'name' => 'zzTest Paniers',
			'places' => 2
		]);

		DutyLib::create($eDuty);

		$this->assertTrue($eDuty->assertUpdate(), 'une distribution active à venir accepte ses postes');

		$this->cancelAll(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]));
		$this->backdate($eDistributionPast, 7);

		$cDistributionReloaded = DistributionLib::getByAmap($eStructure);

		$this->assertFalse(DutyLib::getNew($cDistributionReloaded[$eDistributionCanceled['id']])->assertCreate(), 'une distribution annulée n\'accepte plus de poste');
		$this->assertFalse(DutyLib::getNew($cDistributionReloaded[$eDistributionPast['id']])->assertCreate(), 'une distribution passée non plus');

		// Le poste posé avant l'annulation reste en base : l'état ferme l'écriture, il n'efface rien.
		$this->assertEquals(1, DutyLib::getByDistribution($eDistributionCanceled)->count(), 'et le poste déjà posé est conservé');

	}

	public function testOnlyTheOfficeWrites(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);
		$eDistribution = $cDistribution->first();

		$eDuty = DutyLib::getNew($eDistribution);

		$this->assertTrue($eDuty->canRead(), 'le bureau lit le planning');
		$this->assertTrue($eDuty->canWrite(), 'et l\'écrit');

		$this->connect($this->userEmployee);
		$this->forgetSeed();

		$eDistributionOther = DistributionLib::getById($eDistribution['id']);
		$eDutyOther = DutyLib::getNew($eDistributionOther);

		$this->assertFalse($eDutyOther->canWrite(), 'un compte hors du collectif n\'écrit pas');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('ferme/'.$eStructure['id'].'/permanences', [], 'GET')[0], 'et l\'écran lui est fermé');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('ferme/'.$eStructure['id'].'/configuration/permanences', [], 'GET')[0], 'et la page de réglages aussi');

	}

	public function testScreenStates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		// Deux précautions pour la même raison, la fixture étant partagée et persistante. La fenêtre de
		// saison d'abord : `period()` part d'aujourd'hui + 30 jours, et `shop\DateLib::getCalendarByShop()`
		// n'en retient que les jours encore libres, donc un décor de recette qui occupe les huit semaines
		// par défaut fait refuser la saison entière (`Date::dates.empty`) avant toute assertion. Six mois
		// laissent des jeudis libres derrière le plus long décor que ce chantier ait monté (13 semaines).
		// Les chiffres ensuite : ils se lisent sur ce que l'écran sert (`getStaffable()`), et non sur ce
		// que le test croit avoir posé, une date voisine entrant dans les deux à la fois.
		$cDistribution = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());

		// Les postes enfin : le deuxième état est celui d'une saison qui n'en porte aucun, et un décor de
		// recette en laisse sur ses dates. Le retrait est celui du produit, poste par poste, et la
		// transaction de la méthode le rend au décor. C'est le régime du report qui vide, le geste date
		// par date refusant un poste que quelqu'un tient.
		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDuty) {
				DutyLib::delete($eDuty, refuseIfTaken: FALSE);
			}

		}

		$html = $this->dutyScreen($eStructure);

		$this->assertFalse(str_contains($html, '/amap/duty:create?distribution='), 'sans liste ni poste nulle part, l\'écran propose de les déclarer');
		$this->assertTrue(str_contains($html, ConfigurationUi::urlDuty($eStructure)), 'et mène à la page de réglages');

		$this->report($eStructure, [['zzTest Paniers', 2], ['zzTest Rangement', 1]]);

		$data = $this->dutyData($eStructure);

		$this->assertEquals($cDistribution->getIds(), DutyLib::getStaffable($data->cDistribution, \Clock::date())->getIds(), 'une pile par distribution à venir');
		$this->assertEquals($cDistribution->count(), $data->summary['upcoming'], 'le chiffre des distributions à venir');
		$this->assertEquals(2 * $cDistribution->count(), $data->summary['upcomingDuties'], 'et celui de leurs postes');
		$this->assertEquals(array_fill(0, $cDistribution->count(), [2, 3]), array_values(DutyLib::getStaffable($data->cDistribution, \Clock::date())->makeArray(fn(Distribution $eDistribution) => [$eDistribution['cDuty']->count(), $eDistribution['places']])), 'chaque pile porte les mêmes postes et leurs places');

		$html = $this->dutyScreen($eStructure);

		$this->assertEquals($cDistribution->count(), substr_count($html, '/amap/duty:create?distribution='), 'chaque date porte son ajout de poste');
		$this->assertEquals(2 * $cDistribution->count(), substr_count($html, '/amap/duty:update?id='), 'et chaque poste mène à son panneau');

		// Q2-E est caduque pour l'AMAP depuis la recette du 2026-09-21 : les réglages ont leur page, et
		// l'écran d'exploitation n'en porte plus aucun.
		$this->assertFalse(str_contains($html, '/amap/configuration:doUpdateDuties'), 'l\'écran ne porte plus la liste du collectif');
		$this->assertFalse(str_contains($html, '/amap/configuration:doUpdateDutySettings'), 'ni les réglages');
		$this->assertFalse(str_contains($html, '/amap/configuration:doUpdateDutyEmails'), 'ni les envois automatiques');

		// Écart 1 de la recette du maquetteur : une date qui ne porte aucun poste n'est pas « complète »,
		// elle n'est pas préparée. La tuile en comptait une pendant que la tête de pile de cette même date
		// disait « Aucun poste sur cette distribution », dix pixels plus bas.
		foreach(DutyLib::getByDistribution($cDistribution->first()) as $eDuty) {
			DutyLib::delete($eDuty, refuseIfTaken: FALSE);
		}

		$data = $this->dutyData($eStructure);

		$this->assertEquals('', DutyUi::getDeckBadge($data->cDistribution[$cDistribution->first()['id']]), 'une date vidée de ses postes ne se dit pas complète');
		$this->assertEquals(2 * ($cDistribution->count() - 1), $data->summary['upcomingDuties'], 'et ses deux postes sortent du compte');

		// L'état « aucune distribution à venir » s'obtient en annulant tout ce que l'AMAP porte, et non en
		// comptant sur une base que personne n'a touchée : il s'affirmait avant la saison, donc une seule
		// date laissée par une recette le rendait rouge sans rien dire du lot (relevé de l'architecte, le
		// 2026-09-21). Passer par l'annulation éprouve en plus la borne de `getStaffable()`, qu'un écran
		// vide ne montrait pas.
		$this->cancelAll(DistributionLib::getByAmap($eStructure));

		$html = $this->dutyScreen($eStructure);

		$this->assertTrue(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'toutes les dates annulées, l\'écran renvoie à la saison');
		$this->assertFalse(str_contains($html, '/amap/duty:create?distribution='), 'et n\'empile rien');

		// Le même écran vide, mais sur une saison qui ne peut plus se poser : le geste ne s'offre pas, il
		// mène à ce qui manque. Les deux manques mènent chacun ailleurs : les deux bras se vérifient donc.
		$this->unpoint($eStructure);

		$html = $this->dutyScreen($eStructure);

		$this->assertTrue(str_contains($html, '/shop/point:create?structure='.$eStructure['id']), 'sans point, l\'écran ne mène pas où il s\'ajoute');

		$this->solePoint($eStructure);
		$this->configure($eStructure);
		$this->unconfigure($eStructure);

		$html = $this->dutyScreen($eStructure);

		$this->assertTrue(str_contains($html, ConfigurationUi::urlUpdate($eStructure)), 'sans jour de distribution, l\'écran ne mène pas là où il se pose');
		$this->assertFalse(str_contains($html, DistributionUi::urlCreateCollection($eStructure)), 'et aucun des deux manques n\'offre la saison');

	}

	/**
	 * La garde d'écran vide dit « rien nulle part » et non « aucune liste déclarée » : une base qui a
	 * servi avant que `Configuration.duties` n'existe porte des postes date par date, et la garde posée
	 * sur la seule liste cacherait derrière « Aucun poste » ce que treize piles montrent.
	 */
	public function testScreenKeepsWhatDatesCarryWithoutAList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());

		DutyLib::create(new Duty([
			'distribution' => $cDistribution->first(),
			'name' => 'zzTest Paniers',
			'places' => 2
		]));

		$this->assertEquals([], ConfigurationLib::readByStructure($eStructure)['duties'], 'le collectif n\'a déclaré aucune liste');

		$html = $this->dutyScreen($eStructure);

		$this->assertTrue(str_contains($html, '/amap/duty:create?distribution='.$cDistribution->first()['id']), 'et pourtant l\'écran ne se dit pas vide, il rend ses piles');

	}

	/**
	 * La page de réglages : ce qu'elle ouvre, et l'état de la case « Remplacer », qui n'est cochée que
	 * quand elle ne remplacerait rien.
	 */
	public function testSettingsPageOpensTheListAndTheChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDuty) {
				DutyLib::delete($eDuty, refuseIfTaken: FALSE);
			}

		}

		$html = $this->settingsPage($eStructure);

		$this->assertEquals(1, substr_count($html, 'name="name[0]"'), 'sans liste déclarée, la page s\'ouvre sur une ligne vide');
		$this->assertFalse(str_contains($html, 'name="name[1]"'), 'une seule');
		$this->assertTrue(str_contains($html, 'amap-duty-remove'), 'la ligne n\'a pas le bouton que le script écoute pour la retirer');
		$this->assertTrue($this->reportCheckbox($html), 'et la case est cochée, aucune date ne portant de poste');

		$this->report($eStructure, [['zzTest Paniers', 2], ['zzTest Rangement', 1]]);

		$html = $this->settingsPage($eStructure);

		// Le champ du nom seul : chaque ligne enregistrée poste aussi son nom en caché (`DutyRenameTest`).
		$this->assertEquals(1, preg_match_all('/name="name\[\d+\]" type="text" value="zzTest Paniers"/', $html), 'la liste déclarée rouvre en saisie');
		$this->assertEquals(1, preg_match_all('/name="name\[\d+\]" type="text" value="zzTest Rangement"/', $html), 'chaque poste sur sa ligne');
		$this->assertFalse($this->reportCheckbox($html), 'et la case se décoche : le report écraserait des postes déjà posés');

		// Le geste destructeur ne se propose coché que quand il n'a rien à détruire : la liste reste
		// déclarée, les dates sont vidées à la main, la case revient cochée.
		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDuty) {
				DutyLib::delete($eDuty, refuseIfTaken: FALSE);
			}

		}

		$this->assertTrue($this->reportCheckbox($this->settingsPage($eStructure)), 'les dates vidées, elle se recoche');

		// L'état que le panneau ne pouvait pas atteindre : la page s'ouvre par le menu à tout moment,
		// saison finie comprise. « Remplacer les postes des 0 distributions à venir » n'a pas de sens.
		$this->cancelAll(DistributionLib::getByAmap($eStructure));

		$this->assertEquals(NULL, $this->reportCheckbox($this->settingsPage($eStructure)), 'sans date à venir, la case ne se rend pas');

	}

	/**
	 * Le report est un choix (recette du 2026-09-21, « le report sur les futures est
	 * optionnel, on laisse le choix au user ») : décoché, la liste s'enregistre et aucune date ne bouge.
	 */
	public function testReportIsOptional(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);

		$this->assertEquals('Configuration::dutyListUpdated', $this->reportFqn($eStructure, [['zzTest Paniers', 2]], report: FALSE), 'sans la case, le message ne parle pas de report');
		$this->assertEquals([['name' => 'zzTest Paniers', 'places' => 2, 'point' => NULL]], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure)), 'et la liste du collectif est pourtant enregistrée');

		foreach($this->names($cDistribution) as $names) {
			$this->assertEquals([], $names, 'aucune date ne bouge');
		}

		$this->assertEquals('Configuration::dutyListReported', $this->reportFqn($eStructure, [['zzTest Paniers', 2]]), 'avec la case, le message annonce le report');

		foreach($this->names($cDistribution) as $names) {
			$this->assertEquals(['zzTest Paniers:2'], $names, 'et les dates sont alignées');
		}

		// Le compte des postes à venir est relu **après** le commit. Lu avant, il vaudrait zéro sur une
		// saison que le report vient de remplir, et le formulaire renvoyé proposerait la case cochée —
		// c'est-à-dire le geste destructeur armé d'avance, juste après l'avoir joué.
		$data = $this->reportData($eStructure, [['zzTest Paniers', 2]]);

		$this->assertEquals($cDistribution->count(), $data->upcomingDuties, 'le compte des postes à venir est celui d\'après le report');
		$this->assertFalse($this->reportCheckbox(new ConfigurationUi()->getDutyListForm($data->e, $data->duties, $data->cPointDuty, $data->fingerprint, $data->cDistribution->count(), $data->upcomingDuties)), 'et la case que le formulaire renvoie ne se propose plus cochée');

		// Le POST se forge même quand la case ne se rend pas : `$report` se recalcule côté serveur, sinon
		// le message de succès annoncerait un report qui n'a rien aligné.
		$this->cancelAll(DistributionLib::getByAmap($eStructure));

		$this->assertEquals('Configuration::dutyListUpdated', $this->reportFqn($eStructure, [['zzTest Rangement', 1]]), 'sans date à venir, une case forgée ne reporte rien');
		$this->assertEquals([['name' => 'zzTest Rangement', 'places' => 1, 'point' => NULL]], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure)), 'et seule la liste est écrite');

		foreach($this->names(DistributionLib::getByAmap($eStructure)) as $names) {
			$this->assertEquals(['zzTest Paniers:2'], $names, 'les dates annulées gardent ce qu\'elles portaient');
		}

	}

	/**
	 * Les deux formulaires de la page sont deux gestes indépendants depuis la recette du
	 * 2026-09-21 : chacun écrit ce que son titre annonce, et l'échec de l'un ne touche pas l'autre.
	 * C'est la première page du produit à porter deux « Enregistrer », d'où ce test.
	 */
	public function testTheTwoFormsAreIndependent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);

		$this->report($eStructure, [['zzTest Paniers', 2]]);

		// Le bouton des réglages n'écrit que ses deux colonnes : la liste et les dates ne bougent pas,
		// et il n'a plus rien à refuser du côté des postes.
		$this->assertEquals([\ViewAction::class, NULL], $this->signup($eStructure, Configuration::OFFICE, '2'), 'les réglages s\'enregistrent seuls');
		$dutyRemindDaysBefore = ConfigurationLib::readByStructure($eStructure)['dutyRemindDays'];

		$this->assertEquals([\ViewAction::class, NULL], $this->emails($eStructure, '5', '10'), 'les envois aussi, sur leur propre bouton');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertEquals(Configuration::OFFICE, $eConfiguration['dutyMode'], 'et le mode d\'inscription est écrit');
		$this->assertEquals(2, $eConfiguration['dutySignupDays'], 'comme la fermeture des inscriptions');
		$this->assertEquals($dutyRemindDaysBefore, $eConfiguration['dutyRemindDays'], 'le délai de rappel s\'écrit encore depuis les envois de la permanence');
		$this->assertEquals(10, $eConfiguration['dutyAlertDays'], 'et celui de l\'alerte au bureau');
		$this->assertEquals([['name' => 'zzTest Paniers', 'places' => 2, 'point' => NULL]], DutyLib::getTemplate($eConfiguration, DutyLib::getPoints($eStructure)), 'sans toucher à la liste du collectif');

		foreach($this->names($cDistribution) as $names) {
			$this->assertEquals(['zzTest Paniers:2'], $names, 'ni aux dates');
		}

		// Un refus de chaque côté reste dans son formulaire : le mode d'inscription refusé ne retient
		// plus la liste, et une ligne de poste refusée ne retient plus les réglages.
		$this->assertEquals([\FailAction::class, 'Configuration::dutyMode.check'], $this->signup($eStructure, 'zzTest'), 'un mode d\'inscription refusé ne dit que lui');
		$this->assertEquals([\FailAction::class, 'Duty::places.check'], $this->report($eStructure, [['zzTest Rangement', 0]]), 'et une ligne refusée ne dit qu\'elle');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertEquals(Configuration::OFFICE, $eConfiguration['dutyMode'], 'les réglages d\'avant tiennent');
		$this->assertEquals([['name' => 'zzTest Paniers', 'places' => 2, 'point' => NULL]], DutyLib::getTemplate($eConfiguration, DutyLib::getPoints($eStructure)), 'et la liste d\'avant aussi');

		// Le bouton de la liste n'écrit toujours pas les réglages : un `dutyMode` glissé dans son POST
		// ne passe par aucun `build()`, `getPropertiesUpdate()` ne le portant pas davantage.
		$this->executePage('amap/configuration:doUpdateDuties', [
			'amap' => $eStructure['id'],
			'fingerprint' => DutyLib::getFingerprint($eConfiguration, DutyLib::getPoints($eStructure)),
			'dutyMode' => Configuration::FREE,
			'name' => [0 => 'zzTest Rangement'],
			'places' => [0 => 1]
		]);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertEquals([['name' => 'zzTest Rangement', 'places' => 1, 'point' => NULL]], DutyLib::getTemplate($eConfiguration, DutyLib::getPoints($eStructure)), 'la liste s\'enregistre seule');

		// Chaque bouton ne renvoie que son propre bloc : celui de la liste remplace `#amap-duty-list`,
		// celui des réglages ne renvoie aucun HTML. Sans ce nœud, le seul geste possible serait de
		// rejouer la page, donc d'effacer la saisie non enregistrée de l'autre formulaire.
		$html = $this->settingsPage($eStructure);

		$this->assertEquals(1, substr_count($html, 'id="amap-duty-list"'), 'la liste porte le seul nœud que son bouton renvoie');

		$this->assertTrue(str_contains(new ConfigurationUi()->getDutySignupForm($eConfiguration), 'id="amap-duty-list"') === FALSE, 'et les réglages n\'en portent aucun');
		$this->assertEquals(Configuration::OFFICE, $eConfiguration['dutyMode'], 'et un mode d\'inscription glissé dans son POST n\'est pas écrit');

	}

	public function testPrepareRefusesWhatCannotBeReported(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);

		$this->assertEquals([\FailAction::class, 'Duty::name.duplicate'], $this->report($eStructure, [['zzTest Paniers', 2], ['zzTest Paniers', 1]]), 'deux lignes du même nom sont refusées');
		$this->assertEquals(0, DutyLib::getByDistribution($cDistribution->first())->count(), 'et rien n\'est écrit');

		$this->assertEquals([\FailAction::class, 'Duty::places.check'], $this->report($eStructure, [['zzTest Paniers', 0]]), 'zéro personne attendue est refusé');
		$this->assertEquals([\FailAction::class, 'Duty::name.check'], $this->report($eStructure, [['', 2]]), 'un poste sans nom est refusé');

		$tooMany = [];

		for($index = 0; $index <= Duty::LIMIT; $index++) {
			$tooMany[] = ['zzTest Poste '.$index, 1];
		}

		$this->assertEquals([\FailAction::class, 'Duty::tooMany'], $this->report($eStructure, $tooMany), 'au delà du plafond, la liste entière est refusée');
		$this->assertEquals(0, DutyLib::getByDistribution($cDistribution->first())->count(), 'et rien n\'est écrit');

		// Une ligne vide des deux côtés est un emplacement que la page propose : elle ne demande rien,
		// elle ne refuse rien.
		$this->assertEquals([\ViewAction::class, NULL], $this->report($eStructure, [['zzTest Paniers', 2], ['', '']]), 'une ligne vide est ignorée');
		$this->assertEquals(['zzTest Paniers:2'], $this->names($cDistribution)[$cDistribution->first()['id']], 'et seul le poste rempli est écrit');

		// Deux formes qu'aucune page ne produit et qu'un POST forgé atteint : le champ posté en
		// scalaire, que `POST(…, 'array')` ramène à un tableau d'une ligne, et le champ imbriqué d'un
		// cran de plus, que `(array)` ne déplie pas. Sans les deux gardes, la première levait un
		// `TypeError` et la seconde écrivait des postes nommés « Array » derrière un `Warning` qui
		// cassait le `JSON.parse` du client.
		$this->assertEquals([\FailAction::class, 'Duty::places.check'], $this->executePage('amap/configuration:doUpdateDuties', ['amap' => $eStructure['id'], 'name' => 'zzTest Paniers', 'places' => 'zzTest']), 'un champ posté en scalaire est refusé, pas levé');
		$this->assertEquals([\FailAction::class, 'Duty::name.check'], $this->report($eStructure, [[['zzTest Paniers'], 2]]), 'un nom imbriqué est refusé');
		$this->assertEquals([\FailAction::class, 'Duty::places.check'], $this->report($eStructure, [['zzTest Paniers', [2]]]), 'un effectif imbriqué est refusé');
		$this->assertEquals(['zzTest Paniers:2'], $this->names($cDistribution)[$cDistribution->first()['id']], 'et aucun des trois n\'a rien écrit');

		// Arbitré le 2026-09-21, verbatim « Refuser la liste vide ». Le refus ne garde plus le
		// seul report, qui est devenu facultatif : il garde la liste du collectif, qu'une déclaration vide
		// effacerait. Vider une saison reste possible date par date, par le geste qui demande
		// confirmation.
		//
		// Le refus ne double jamais celui d'une ligne rejetée : `executePage()` rend tous les fails,
		// séparés par une virgule, donc les assertions ci-dessus rougiraient si `Duty::empty` s'y ajoutait.
		$this->assertEquals([\FailAction::class, 'Duty::empty'], $this->report($eStructure, [['', '']]), 'une liste dont toutes les lignes sont vides est refusée');
		$this->assertEquals([\FailAction::class, 'Duty::empty'], $this->report($eStructure, [], report: FALSE), 'un envoi sans aucune ligne aussi, la case décochée');
		$this->assertEquals(['zzTest Paniers:2'], $this->names($cDistribution)[$cDistribution->first()['id']], 'et les postes déjà posés tiennent');
		$this->assertEquals([['name' => 'zzTest Paniers', 'places' => 2, 'point' => NULL]], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure)), 'comme la liste du collectif');

	}

	public function testReportAlignsEveryUpcomingDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);

		$this->assertEquals([\ViewAction::class, NULL], $this->report($eStructure, [['zzTest Paniers', 2], ['zzTest Rangement', 1]]), 'le report passe');

		foreach($this->names($cDistribution) as $names) {
			$this->assertEquals(['zzTest Paniers:2', 'zzTest Rangement:1'], $names, 'chaque distribution à venir porte la liste');
		}

		$before = DutyLib::getByDistribution($cDistribution->first())->getIds();

		$this->report($eStructure, [['zzTest Paniers', 2], ['zzTest Rangement', 1]]);

		$this->assertEquals($before, DutyLib::getByDistribution($cDistribution->first())->getIds(), 'rejoué à l\'identique, il n\'écrit rien de neuf');

		// R-52 : une date corrigée à la main, que le report écrase ensuite (arbitrage du 2026-09-21).
		$eDistributionCorrected = $cDistribution->last();

		DutyLib::create(new Duty([
			'distribution' => $eDistributionCorrected,
			'name' => 'zzTest Accueil',
			'places' => 1
		]));

		$this->assertEquals(['zzTest Paniers:2', 'zzTest Rangement:1', 'zzTest Accueil:1'], $this->names($cDistribution)[$eDistributionCorrected['id']], 'la correction date par date tient');

		$this->report($eStructure, [['zzTest Paniers', 3]]);

		foreach($this->names($cDistribution) as $names) {
			$this->assertEquals(['zzTest Paniers:3'], $names, 'le report aligne tout : ajout, places et retrait, la correction comprise');
		}

	}

	public function testReportLeavesPastAndCanceledAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistribution = $this->season($eStructure);

		$this->report($eStructure, [['zzTest Paniers', 2]]);

		$eDistributionPast = $cDistribution->first();
		$eDistributionCanceled = $cDistribution->last();

		$this->backdate($eDistributionPast, 7);
		$this->cancelAll(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]));

		$this->report($eStructure, [['zzTest Rangement', 1]]);

		$names = $this->names(DistributionLib::getByAmap($eStructure));

		$this->assertEquals(['zzTest Paniers:2'], $names[$eDistributionPast['id']], 'une distribution passée garde ses postes');
		$this->assertEquals(['zzTest Paniers:2'], $names[$eDistributionCanceled['id']], 'une distribution annulée aussi');

	}

	/**
	 * Une saison neuve reconduit la liste du collectif, et non la photo de la date qui précède : la
	 * correction posée sur la dernière date ne se propage plus à la saison suivante.
	 */
	public function testSeasonCopiesTheTemplate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistributionFirst = $this->season($eStructure, 2);

		$this->report($eStructure, [['zzTest Paniers', 2], ['zzTest Rangement', 1]]);

		// La dernière date porte un poste qu'elle seule a : ce que les dates neuves recopient dit alors
		// d'où elles partent, ce que deux listes identiques tairaient.
		DutyLib::create(new Duty([
			'distribution' => $cDistributionFirst->last(),
			'name' => 'zzTest Accueil',
			'places' => 1
		]));

		$eShop = $this->shop($eStructure);

		// ⚠️ Le décalage se compte en **jeudis de la fenêtre**, pas en distributions de l'AMAP : `season()`
		// rend `getByAmap()`, donc une date qu'une autre session a laissée sur la structure de référence
		// gonflerait le compte et déplacerait le jeudi visé. Le calendrier, lui, ne dépend de personne.
		// Et les dates neuves se reconnaissent à leur id, absent du relevé d'avant.
		[, , $thursdaysSeason] = $this->period(2);
		[, , $thursdays] = $this->period(6);
		$thursdaysNext = array_slice($thursdays, count($thursdaysSeason));

		$idsBefore = DistributionLib::getByAmap($eStructure)->getIds();

		$cDate = $this->prepare($eStructure, $eShop, $thursdaysNext[0], end($thursdaysNext), $thursdaysNext);

		DistributionLib::createCollection($eStructure, $cDate);

		$cDistributionNew = DistributionLib::getByAmap($eStructure)
			->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $idsBefore, TRUE) === FALSE);

		$this->assertTrue($cDistributionNew->count() > 0, 'des dates neuves sont posées');
		$this->assertEquals(
			array_fill(0, $cDistributionNew->count(), ['zzTest Paniers:2', 'zzTest Rangement:1']),
			array_values($this->names($cDistributionNew)),
			'et elles reçoivent la liste du collectif, pas la correction de la dernière date'
		);

	}

	public function testSeasonCopiesNothingWithoutTheFeature(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistributionFirst = $this->season($eStructure, 2);

		$this->report($eStructure, [['zzTest Paniers', 2]]);

		$this->features($eStructure, []);

		$eShop = $this->shop($eStructure);

		// Même précaution que `testSeasonCopiesTheTemplate()` : le décalage se compte en jeudis, et les
		// dates neuves se reconnaissent à leur id.
		[, , $thursdaysSeason] = $this->period(2);
		[, , $thursdays] = $this->period(6);
		$thursdaysNext = array_slice($thursdays, count($thursdaysSeason));

		$idsBefore = DistributionLib::getByAmap($eStructure)->getIds();

		$cDate = $this->prepare($eStructure, $eShop, $thursdaysNext[0], end($thursdaysNext), $thursdaysNext);

		DistributionLib::createCollection($eStructure, $cDate);

		$cDistributionNew = DistributionLib::getByAmap($eStructure)
			->find(fn(Distribution $eDistribution) => in_array($eDistribution['id'], $idsBefore, TRUE) === FALSE);

		$copied = array_filter($this->names($cDistributionNew), fn(array $list) => $list !== []);

		$this->assertTrue($cDistributionNew->count() > 0, 'des dates neuves sont posées');
		$this->assertEquals([], $copied, 'permanences éteintes, la saison neuve ne recopie rien');

	}

	/**
	 * L'engagement de la charte (G9-29 T1) : le nombre de permanences demandé à chaque adhérent par
	 * saison, que le bilan de saison compare aux permanences faites. Il voyage avec les réglages
	 * d'inscription, se vide, et refuse zéro : « aucune permanence demandée » s'écrit en le laissant vide,
	 * sans quoi le bilan dirait « tenu » de tout le monde au lieu de taire la colonne.
	 */
	public function testDutiesRequiredTravelsWithTheSignupSettings(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		// L'engagement est un réglage de la charte, allumée avec les permanences.
		$this->features($eStructure, ['duties', 'charter']);

		$this->assertEquals(NULL, ConfigurationLib::readByStructure($eStructure)['dutiesRequired'], 'une AMAP naît sans engagement');

		$this->assertTrue(str_contains($this->settingsPage($eStructure), 'name="dutiesRequired"'), 'le réglage est sur la page des permanences');

		$this->assertEquals([\ViewAction::class, NULL], $this->signup($eStructure, Configuration::FREE, '', '2'), 'l\'engagement s\'enregistre avec les réglages d\'inscription');
		$this->assertEquals(2, ConfigurationLib::readByStructure($eStructure)['dutiesRequired'], 'et il est écrit');

		$this->assertEquals([\FailAction::class, 'Configuration::dutiesRequired.check'], $this->signup($eStructure, Configuration::FREE, '', '0'), 'zéro est refusé');
		$this->assertEquals(2, ConfigurationLib::readByStructure($eStructure)['dutiesRequired'], 'et l\'engagement d\'avant tient');

		$this->assertEquals([\ViewAction::class, NULL], $this->signup($eStructure, Configuration::FREE), 'vide, il passe');
		$this->assertEquals(NULL, ConfigurationLib::readByStructure($eStructure)['dutiesRequired'], 'et l\'engagement est retiré');

	}

	/**
	 * Ce que la pile d'une date lit sans le calculer (`DutyLib::applyStaffing()`) : les places qui
	 * restent à chaque poste, les inscrits de la date, et le poste en surnombre que `synchronize()`
	 * laisse quand on baisse ses places sous ses inscrits.
	 *
	 * Le décor est monté à la main, sans `build()` ni base : `applyStaffing()` ne fait que compter ce
	 * qu'on lui donne, et un poste en surnombre est précisément ce que le formulaire ne fabrique pas.
	 */
	public function testStaffingCountsWhatIsMissing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$volunteers = fn(int ...$ids) => new \Collection(array_combine($ids, array_map(fn(int $id) => new Volunteer(['id' => $id]), $ids)));

		$cDistribution = new \Collection([
			1 => new Distribution(['id' => 1, 'status' => Distribution::ACTIVE]),
			2 => new Distribution(['id' => 2, 'status' => Distribution::ACTIVE]),
			3 => new Distribution(['id' => 3, 'status' => Distribution::ACTIVE]),
			4 => new Distribution(['id' => 4, 'status' => Distribution::ACTIVE]),
			5 => new Distribution(['id' => 5, 'status' => Distribution::CANCELED])
		]);

		$ccDuty = new \Collection([
			// À moitié pourvue : un poste tenu, un poste qui manque d'une personne, un poste en surnombre.
			1 => new \Collection([
				11 => new Duty(['id' => 11, 'places' => 1]),
				12 => new Duty(['id' => 12, 'places' => 2]),
				13 => new Duty(['id' => 13, 'places' => 1])
			]),
			// Complète.
			2 => new \Collection([
				21 => new Duty(['id' => 21, 'places' => 2])
			]),
			// Vide.
			3 => new \Collection([
				31 => new Duty(['id' => 31, 'places' => 1]),
				32 => new Duty(['id' => 32, 'places' => 2])
			]),
			// Sans poste.
			4 => new \Collection(),
			// Annulée, son poste vide.
			5 => new \Collection([
				51 => new Duty(['id' => 51, 'places' => 1])
			])
		]);

		$ccVolunteer = new \Collection([
			11 => $volunteers(101),
			12 => $volunteers(102),
			13 => $volunteers(103, 104),
			21 => $volunteers(201, 202),
			31 => new \Collection(),
			32 => new \Collection(),
			51 => new \Collection()
		]);

		DutyLib::applyStaffing($cDistribution, $ccDuty, $ccVolunteer);

		$cDutyHalf = $cDistribution[1]['cDuty'];

		$this->assertEquals([11 => 0, 12 => 1, 13 => -1], $cDutyHalf->makeArray(fn(Duty $eDuty) => $eDuty['free'], TRUE), 'chaque poste ne compte pas ce qui lui reste, ou le surnombre est ramené à zéro');
		$this->assertEquals(2, $cDutyHalf[13]['filled'], 'le poste en surnombre ne compte pas tous ses inscrits');
		$this->assertEquals([4, 4, 1], [$cDistribution[1]['places'], $cDistribution[1]['filled'], $cDistribution[1]['unstaffed']], 'la date à moitié pourvue ne compte pas ses places, ses inscrits et son seul poste à pourvoir');

		$this->assertEquals([2, 2, 0], [$cDistribution[2]['places'], $cDistribution[2]['filled'], $cDistribution[2]['unstaffed']], 'la date complète ne se lit pas complète');
		$this->assertEquals([3, 0, 2], [$cDistribution[3]['places'], $cDistribution[3]['filled'], $cDistribution[3]['unstaffed']], 'la date vide ne se lit pas vide');

		// Six inscriptions posées dans le décor : la somme des dates les compte toutes, surnombre compris.
		$this->assertEquals(6, array_sum($cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution['filled'])), 'les dates ne comptent plus toutes les inscriptions');

		$this->assertEquals(
			[1 => Duty::STAFFING_PARTIAL, 2 => Duty::STAFFING_COMPLETE, 3 => Duty::STAFFING_NONE, 4 => NULL, 5 => Duty::STAFFING_NONE],
			$cDistribution->makeArray(fn(Distribution $eDistribution) => $eDistribution['staffing'], TRUE),
			'chaque date ne prend pas l\'état que sa pastille et son filtre lisent, ou une date sans poste en prend un'
		);

		$this->assertEquals(
			[Duty::STAFFING_NONE => 1, Duty::STAFFING_PARTIAL => 1, Duty::STAFFING_COMPLETE => 1],
			DutyLib::getSummary($cDistribution)['staffing'],
			'la ligne de chiffres compte la date sans poste ou la date annulée'
		);

	}

	/**
	 * Les colonnes de la grille suivent l'ordre où chaque nom paraît la première fois, sans la casse, et
	 * un nom posé deux fois sur une date en ouvre une seconde, voisine de la première, au lieu d'effacer
	 * le premier poste. Une date annulée et une date de deux points n'en ouvrent aucune et ne portent
	 * pas de cases rangées.
	 *
	 * Décor monté à la main, comme `testStaffingCountsWhatIsMissing()` : la méthode ne lit que ce que
	 * `getPlanning()` a posé, et deux postes du même nom sur une date ne se fabriquent pas par le
	 * formulaire des réglages.
	 */
	public function testColumnsFollowTheFirstAppearanceOfEachName(): void {

		$duty = fn(int $id, string $name) => new Duty(['id' => $id, 'name' => $name]);

		$distribution = fn(int $id, string $status, int $points, array $cDuty) => new Distribution([
			'id' => $id,
			'status' => $status,
			'cPointDuty' => new \Collection(array_map(fn(int $point) => new \shop\Point(['id' => $point]), range(1, $points))),
			'cDuty' => new \Collection($cDuty)
		]);

		$cDistribution = new \Collection([
			1 => $distribution(1, Distribution::ACTIVE, 1, [11 => $duty(11, 'Accueil'), 12 => $duty(12, 'Paniers')]),
			2 => $distribution(2, Distribution::ACTIVE, 1, [21 => $duty(21, 'Paniers'), 22 => $duty(22, 'accueil'), 23 => $duty(23, 'Caisse'), 24 => $duty(24, 'Caisse'), 25 => $duty(25, 'ACCUEIL')]),
			3 => $distribution(3, Distribution::CANCELED, 1, [31 => $duty(31, 'Rangement')]),
			4 => $distribution(4, Distribution::ACTIVE, 2, [41 => $duty(41, 'Vrac')])
		]);

		$columns = DutyLib::getColumns($cDistribution);

		$this->assertEquals(['accueil#1' => 'Accueil', 'accueil#2' => 'Accueil', 'paniers#1' => 'Paniers', 'caisse#1' => 'Caisse', 'caisse#2' => 'Caisse'], $columns, 'les colonnes ne suivent pas l\'ordre des noms, confondent deux postes du même nom, écartent deux colonnes du même nom ou leur donnent deux libellés, ou une date hors grille en ouvre une');

		DutyLib::applyColumns($cDistribution, $columns);

		$ids = fn(Distribution $eDistribution) => array_map(fn(Duty $eDuty) => $eDuty->empty() ? NULL : $eDuty['id'], $eDistribution['dutyColumns']);

		$this->assertEquals(['accueil#1' => 11, 'accueil#2' => NULL, 'paniers#1' => 12, 'caisse#1' => NULL, 'caisse#2' => NULL], $ids($cDistribution[1]), 'la première date ne laisse pas vides les cases qu\'elle n\'a pas');
		$this->assertEquals(['accueil#1' => 22, 'accueil#2' => 25, 'paniers#1' => 21, 'caisse#1' => 23, 'caisse#2' => 24], $ids($cDistribution[2]), 'la seconde date ne range pas ses postes sous leur colonne, casse et doublon compris');
		$this->assertEquals([], $cDistribution[3]['dutyColumns'], 'la date annulée porte des cases rangées');
		$this->assertEquals([], $cDistribution[4]['dutyColumns'], 'la date de deux points porte des cases rangées');

	}

	/**
	 * Le bloc des permanences de l'accueil (`DutyLib::getToStaff()`) regarde les quatre prochaines dates
	 * qui se tiennent : une date annulée n'entre pas dans la borne, et laisse passer la cinquième.
	 *
	 * Le décor est monté à la main, sans base, comme `testStaffingCountsWhatIsMissing()` : la méthode ne
	 * fait que trier ce que `applyStaffing()` a compté, et un poste en surnombre ne se fabrique pas par
	 * le formulaire.
	 */
	public function testToStaffWatchesTheNextFourDates(): void {

		$ePoint = new \shop\Point(['id' => 1]);

		$distribution = fn(int $id, string $status, array $frees) => new Distribution([
			'id' => $id,
			'status' => $status,
			'shopDate' => new \shop\Date(['deliveryDate' => '2026-10-0'.$id]),
			'cPoint' => new \Collection([1 => $ePoint]),
			'cDuty' => new \Collection(array_combine(
				array_map(fn(int $rank) => $id * 10 + $rank, array_keys($frees)),
				array_map(fn(int $rank, int $free) => new Duty(['id' => $id * 10 + $rank, 'free' => $free]), array_keys($frees), $frees)
			))
		]);

		$cDistribution = new \Collection([
			// Un poste tenu, un poste qui manque de deux personnes, un poste en surnombre.
			1 => $distribution(1, Distribution::ACTIVE, [0, 2, -1]),
			2 => $distribution(2, Distribution::CANCELED, [1]),
			// Pourvue : elle ne se montre pas, mais elle compte dans les quatre dates regardées.
			3 => $distribution(3, Distribution::ACTIVE, [0]),
			4 => $distribution(4, Distribution::ACTIVE, [1]),
			5 => $distribution(5, Distribution::ACTIVE, [3]),
			6 => $distribution(6, Distribution::ACTIVE, [1])
		]);

		$toStaff = DutyLib::getToStaff($cDistribution);

		$this->assertEquals([1, 4, 5], $toStaff['cDistribution']->getIds(), 'les dates qui manquent de monde parmi les quatre prochaines qui se tiennent, la cinquième entrant à la place de l\'annulée');
		$this->assertEquals([11], $toStaff['cDistribution'][1]['cDutyToStaff']->getIds(), 'seul le poste qui manque de monde, ni le tenu ni le surnombre');
		$this->assertEquals(6, $toStaff['places'], 'le compteur somme les places à pourvoir');
		$this->assertEquals(5, $toStaff['eDistributionLast']['id'], 'le bloc va jusqu\'à la quatrième date regardée');

		$toStaff = DutyLib::getToStaff(new \Collection([
			3 => $distribution(3, Distribution::ACTIVE, [0, -1])
		]));

		$this->assertTrue($toStaff['cDistribution']->empty(), 'tout pourvu, rien à montrer');
		$this->assertEquals(0, $toStaff['places'], 'et rien à compter');

	}

	/**
	 * L'écran liste une date annulée parmi les dates à venir, et elle ne s'y écrit plus : ni poste à
	 * ajouter, ni inscription. Le bloc des permanences de l'accueil l'ignore.
	 */
	public function testSeasonKeepsCanceledDatesWithoutRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		$cDistributionSeason = DutyLib::getStaffable($this->season($eStructure, 26), \Clock::date());
		$eDistributionCanceled = $cDistributionSeason->first();

		foreach(DutyLib::getByDistributions($cDistributionSeason) as $cDuty) {

			foreach($cDuty as $eDuty) {
				DutyLib::delete($eDuty, refuseIfTaken: FALSE);
			}

		}

		DutyLib::create(new Duty([
			'distribution' => $eDistributionCanceled,
			'name' => 'zzTest Paniers',
			'places' => 2
		]));

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]), Distribution::CANCELED);

		$cDistribution = DutyLib::getPlanning(DistributionLib::getByAmap($eStructure));
		$eDistribution = $cDistribution[$eDistributionCanceled['id']];

		$this->assertEquals(Distribution::CANCELED, $eDistribution['status'], 'la date annulée reste dans la liste');
		$this->assertEquals([FALSE, FALSE], [$eDistribution['assertDuty'], $eDistribution['assertVolunteer']], 'sans poste à ajouter ni inscription');
		$this->assertTrue($cDistribution[array_values(iterator_to_array($cDistributionSeason))[1]['id']]['assertDuty'], 'quand la suivante s\'écrit toujours');
		$this->assertFalse(DutyLib::getToStaff($cDistribution)['cDistribution']->offsetExists($eDistributionCanceled['id']), 'et son poste vide n\'est pas à pourvoir');

	}

	public function testEveryFailHasItsMessage(): void {

		$fqns = [
			'Duty::empty',
			'Duty::name.check',
			'Duty::name.duplicate',
			'Duty::places.check',
			'Duty::tooMany',
			'Configuration::dutyMode.check',
			'Configuration::dutyRemindDays.check',
			'Configuration::dutyAlertDays.check',
			'Configuration::dutiesRequired.check',
		];

		foreach($fqns as $fqn) {
			$this->assertTrue(AlertUi::getError($fqn) !== NULL, $fqn.' a son message dans AlertUi');
		}

		$successes = [
			'Duty::created',
			'Duty::updated',
			'Duty::deleted',
			'Configuration::dutyListUpdated',
			'Configuration::dutyListReported',
			'Configuration::dutySignupUpdated',
			'Configuration::dutyEmailsUpdated',
		];

		foreach($successes as $fqn) {
			$this->assertTrue(AlertUi::getSuccess($fqn) !== NULL, $fqn.' a son message de succès');
		}

	}

}
?>
