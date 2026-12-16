<?php
namespace amap;

/**
 * Renommer une ligne de la liste du collectif renomme les postes des distributions à venir, sans les
 * retirer, et garde leurs inscriptions, que la case du report soit cochée ou non.
 *
 * Ce qui est éprouvé ici et qui ne se lit pas dans le code :
 * 1. sans la case, le nom suit sur chaque date à venir, et rien d'autre ne bouge ;
 * 2. avec la case, le poste renommé reste le même poste, ses inscrits compris, et la case aligne
 *    toujours le reste (effectif, retrait, ajout) ;
 * 3. une ligne retirée puis une ligne ajoutée ne sont pas un renommage : le report retire, comme
 *    arbitré le 2026-09-21 ;
 * 4. deux noms échangés, un nom repris à une ligne retirée, ou l'ancien nom repris par une ligne neuve
 *    dans le même envoi, suivent chacun leur poste ;
 * 5. un ancien nom que la liste ne portait pas (POST forgé, empreinte juste) ne renomme rien, et une
 *    distribution passée ou annulée garde le sien ;
 * 6. un formulaire ouvert avant qu'un autre membre du bureau n'ajoute, ne retire, ne renomme une ligne
 *    ou n'en change l'effectif est refusé, avec ou sans la case, et rien n'est écrit, comme un formulaire
 *    ouvert avant la mise en production de l'empreinte, qui n'en poste aucune ; le formulaire que rend
 *    l'enregistrement, à la place de celui de la page, enregistre de nouveau sans rechargement.
 *
 * Le décor est celui des permanences (`DutyFixtureTest`), une transaction par méthode.
 *
 * Lancement : dev/test package=amap file=DutyRename
 */
class DutyRenameTest extends DutyFixtureTest {

	/** Une AMAP d'un seul point, comme `DutyTest` : celles de plusieurs points sont éprouvées par `DutyPoint`. */
	protected function season(\structure\Structure $eStructure, int $weeks = 8): \Collection {

		$this->solePoint($eStructure);

		return parent::season($eStructure, $weeks);

	}

	/**
	 * L'enregistrement de la liste par la chaîne de la page, comme le formulaire le poste : une ligne
	 * par poste, `[nom, effectif, nom à l'ouverture du formulaire]`, le troisième absent pour une ligne
	 * ajoutée. Le formulaire est ouvert à l'instant, sauf quand `$fingerprint` porte l'empreinte d'une
	 * ouverture plus ancienne (`opened()`).
	 */
	private function post(\structure\Structure $eStructure, array $lines, bool $report, ?string $fingerprint = NULL): array {

		return $this->executePage('amap/configuration:doUpdateDuties', $this->input($eStructure, $lines, $report, $fingerprint));

	}

	/** L'envoi de `post()`. */
	private function input(\structure\Structure $eStructure, array $lines, bool $report, ?string $fingerprint): array {

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, l'envoi suivant lirait
		// la liste d'avant.
		$this->forgetSeed();

		$input = [
			'amap' => $eStructure['id'],
			'fingerprint' => $fingerprint ?? $this->opened($eStructure),
			'name' => [],
			'places' => [],
			'previous' => []
		];

		if($report) {
			$input['report'] = 1;
		}

		foreach(array_values($lines) as $index => $line) {

			$input['name'][$index] = $line[0];
			$input['places'][$index] = $line[1];

			if(isset($line[2])) {
				$input['previous'][$index] = $line[2];
			}

		}

		return $input;

	}

	/** Enregistre comme `post()` et rend l'empreinte que porte le formulaire rendu à la place de celui de la page. */
	private function answered(\structure\Structure $eStructure, array $lines, bool $report): string {

		$action = $this->executePageAction('amap/configuration:doUpdateDuties', $this->input($eStructure, $lines, $report, NULL));

		$this->assertTrue($action instanceof \ViewAction, 'l\'enregistrement rend le formulaire');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->fingerprint;

	}

	/** Par date, ses postes sous la forme `nom:effectif:inscrits`. */
	private function duties(\Collection $cDistribution): array {

		$duties = [];

		foreach(DutyLib::getByDistributions($cDistribution) as $distributionId => $cDuty) {
			$duties[$distributionId] = $cDuty->makeArray(fn(Duty $eDuty) => $eDuty['name'].':'.$eDuty['places'].':'.VolunteerLib::countByDuty($eDuty));
		}

		return $duties;

	}

	/** La saison, sa liste posée avec le report, et un inscrit à chaque poste de la première date. */
	private function scene(array $lines): array {

		$eStructure = $this->amap();

		$cDistribution = $this->season($eStructure);

		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, $lines, TRUE), 'la liste se pose avec le report');

		$eDistribution = $cDistribution->first();

		foreach(DutyLib::getByDistribution($eDistribution) as $eDuty) {
			$this->signupCustomer($eDuty, $this->customer($eStructure, 'zzRename '.$eDuty['name'], NULL));
		}

		return [$eStructure, $cDistribution, $eDistribution, DutyLib::getByDistribution($eDistribution)->getIds()];

	}

	public function testRenameWithoutReportFollowsOnEveryUpcomingDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution, $dutyIds] = $this->scene([['zzTest Accueil', 2], ['zzTest Rangement', 1]]);

		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, [['zzTest Accueil et émargement', 3, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement']], FALSE), 'le renommage passe sans la case');

		$duties = $this->duties($cDistribution);

		$this->assertEquals(['zzTest Accueil et émargement:2:1', 'zzTest Rangement:1:1'], $duties[$eDistribution['id']], 'la première date porte le nouveau nom, garde son inscrit, et son effectif, que seule la case aligne');

		foreach($duties as $distributionId => $names) {

			if($distributionId !== $eDistribution['id']) {
				$this->assertEquals(['zzTest Accueil et émargement:2:0', 'zzTest Rangement:1:0'], $names, 'chaque date à venir porte le nouveau nom');
			}

		}

		$this->assertEquals($dutyIds, DutyLib::getByDistribution($eDistribution)->getIds(), 'et ce sont les mêmes postes');

		$this->assertEquals([
			['name' => 'zzTest Accueil et émargement', 'places' => 3, 'point' => NULL],
			['name' => 'zzTest Rangement', 'places' => 1, 'point' => NULL]
		], DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure)), 'la liste enregistrée porte le nouveau nom');

		// La colonne telle qu'elle est écrite, `getTemplate()` ne relisant que trois clés. Ses clés ne se
		// comparent pas dans l'ordre : le type JSON de MySQL les range à sa façon.
		$this->assertEquals([['name', 'places', 'point'], ['name', 'places', 'point']], array_map(function(array $line) {
			$keys = array_keys($line);
			sort($keys);
			return $keys;
		}, ConfigurationLib::readByStructure($eStructure)['duties']), 'et ne garde pas l\'ancien nom');

	}

	public function testRenameWithReportKeepsTheDutyAndItsVolunteers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution, $dutyIds] = $this->scene([['zzTest Accueil', 2], ['zzTest Rangement', 1]]);

		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, [['zzTest Accueil et émargement', 3, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement']], TRUE), 'le renommage passe avec la case');

		$duties = $this->duties($cDistribution);

		$this->assertEquals(['zzTest Accueil et émargement:3:1', 'zzTest Rangement:1:1'], $duties[$eDistribution['id']], 'la première date porte le nouveau nom, l\'effectif reporté, et garde son inscrit');
		$this->assertEquals($dutyIds, DutyLib::getByDistribution($eDistribution)->getIds(), 'le poste n\'est ni retiré ni recréé');

		foreach($duties as $distributionId => $names) {

			if($distributionId !== $eDistribution['id']) {
				$this->assertEquals(['zzTest Accueil et émargement:3:0', 'zzTest Rangement:1:0'], $names, 'chaque date à venir est alignée');
			}

		}

	}

	public function testRemovalAndAdditionStillReplace(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution, $dutyIds] = $this->scene([['zzTest Accueil', 2], ['zzTest Rangement', 1]]);

		// La ligne « Rangement » retirée, une ligne neuve ajoutée : aucune ne porte d'ancien nom.
		$this->post($eStructure, [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Vaisselle', 1]], TRUE);

		$this->assertEquals(['zzTest Accueil:2:1', 'zzTest Vaisselle:1:0'], $this->duties($cDistribution)[$eDistribution['id']], 'le report retire le poste qui n\'est plus dans la liste, son inscrit avec, et pose le neuf');
		$this->assertEquals($dutyIds[0], DutyLib::getByDistribution($eDistribution)->first()['id'], 'et garde celui qui n\'a pas changé');

		// Sans la case, une ligne neuve ne pose rien sur les dates : seul un nom change de lui-même.
		$this->post($eStructure, [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle'], ['zzTest Pesée', 1]], FALSE);

		$this->assertEquals(['zzTest Accueil:2:1', 'zzTest Vaisselle:1:0'], $this->duties($cDistribution)[$eDistribution['id']], 'une ligne ajoutée sans la case ne pose aucun poste');

	}

	public function testSwappedAndReusedNamesFollowTheirDuty(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution, $dutyIds] = $this->scene([['zzTest Accueil', 2], ['zzTest Rangement', 1]]);

		[$dutyAccueil, $dutyRangement] = $dutyIds;

		$this->post($eStructure, [['zzTest Rangement', 2, 'zzTest Accueil'], ['zzTest Accueil', 1, 'zzTest Rangement']], FALSE);

		$cDuty = DutyLib::getByDistribution($eDistribution);

		$this->assertEquals('zzTest Rangement', $cDuty[$dutyAccueil]['name'], 'sans la case, deux noms échangés suivent chacun leur poste');
		$this->assertEquals('zzTest Accueil', $cDuty[$dutyRangement]['name'], 'dans les deux sens');

		$this->post($eStructure, [['zzTest Accueil', 2, 'zzTest Rangement'], ['zzTest Rangement', 1, 'zzTest Accueil']], TRUE);

		$cDuty = DutyLib::getByDistribution($eDistribution);

		$this->assertEquals([$dutyAccueil, $dutyRangement], $cDuty->getIds(), 'avec la case aussi, aucun poste n\'est retiré');
		$this->assertEquals(['zzTest Accueil', 2], [$cDuty[$dutyAccueil]['name'], $cDuty[$dutyAccueil]['places']], 'chacun reprend son nom et l\'effectif de sa ligne');
		$this->assertEquals(['zzTest Rangement', 1], [$cDuty[$dutyRangement]['name'], $cDuty[$dutyRangement]['places']], 'l\'autre aussi');

		// « Rangement » retiré et « Accueil » renommé « Rangement » dans le même envoi : le nom repris
		// suit le poste renommé, et c'est l'autre qui part.
		$this->post($eStructure, [['zzTest Rangement', 2, 'zzTest Accueil']], TRUE);

		$cDuty = DutyLib::getByDistribution($eDistribution);

		$this->assertEquals([$dutyAccueil], $cDuty->getIds(), 'le poste renommé reste, celui de la ligne retirée part');
		$this->assertEquals(['zzTest Rangement:2:1'], $this->duties($cDistribution)[$eDistribution['id']], 'avec son inscrit');

		// L'inverse : « Rangement » renommé « Pesée » et une ligne neuve qui reprend « Rangement », posée
		// avant elle dans la liste. Le poste renommé garde son inscrit, la ligne neuve reçoit un poste neuf.
		$this->post($eStructure, [['zzTest Rangement', 1], ['zzTest Pesée', 2, 'zzTest Rangement']], TRUE);

		$cDuty = DutyLib::getByDistribution($eDistribution);

		$this->assertEquals('zzTest Pesée', $cDuty[$dutyAccueil]['name'], 'une ligne neuve qui reprend l\'ancien nom ne prend pas le poste renommé');
		$this->assertEquals(['zzTest Pesée:2:1', 'zzTest Rangement:1:0'], $this->duties($cDistribution)[$eDistribution['id']], 'qui garde son inscrit');

	}

	public function testOnlyANameOfTheListRenamesAndOnlyUpcomingDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution] = $this->scene([['zzTest Accueil', 2]]);

		$eDistributionPast = $cDistribution->last();
		$eDistributionCanceled = $this->ranked($cDistribution)[1];

		// Une correction date par date, que la liste du collectif ne porte pas. Sans `build()` : le poste
		// est celui que le bureau compose sur son planning.
		DutyLib::create(new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest Vaisselle',
			'places' => 1
		]));

		// Un ancien nom que la liste ne porte pas, par un POST forgé qui poste l'empreinte de la liste
		// enregistrée : la ligne s'enregistre comme une ligne ajoutée, sans renommer le poste posé date
		// par date.
		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Plonge', 1, 'zzTest Vaisselle']], FALSE), 'un ancien nom absent de la liste n\'arrête pas l\'envoi');

		$this->assertEquals(['zzTest Accueil:2:1', 'zzTest Vaisselle:1:0'], $this->duties($cDistribution)[$eDistribution['id']], 'et ne renomme rien');

		$this->backdate($eDistributionPast, 7);
		$this->cancelAll(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]));

		$this->post($eStructure, [['zzTest Accueil et émargement', 2, 'zzTest Accueil'], ['zzTest Plonge', 1, 'zzTest Plonge']], FALSE);

		$duties = $this->duties(DistributionLib::getByAmap($eStructure));

		$this->assertEquals(['zzTest Accueil et émargement:2:1', 'zzTest Vaisselle:1:0'], $duties[$eDistribution['id']], 'une date à venir prend le nouveau nom');
		$this->assertEquals(['zzTest Accueil:2:0'], $duties[$eDistributionPast['id']], 'une distribution passée garde l\'ancien');
		$this->assertEquals(['zzTest Accueil:2:0'], $duties[$eDistributionCanceled['id']], 'une distribution annulée aussi');

	}

	/**
	 * Deux onglets ouverts sur la même liste : le premier enregistre un changement, le second, resté sur
	 * la liste d'avant, enregistre le sien. Chaque changement du premier est joué l'un après l'autre,
	 * le second onglet rouvert entre deux.
	 */
	public function testAStaleFormIsRefusedAndWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution] = $this->scene([['zzTest Accueil', 2], ['zzTest Rangement', 1]]);

		$changes = [
			'une ligne ajoutée' => [
				'first' => [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement'], ['zzTest Vaisselle', 1]],
				'second' => [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Rangement', 2, 'zzTest Rangement']]
			],
			'un effectif changé' => [
				'first' => [['zzTest Accueil', 3, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']],
				'second' => [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement'], ['zzTest Plonge', 1, 'zzTest Vaisselle']]
			],
			'un nom changé' => [
				'first' => [['zzTest Accueil et émargement', 3, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']],
				'second' => [['zzTest Accueil des adhérents', 3, 'zzTest Accueil'], ['zzTest Rangement', 1, 'zzTest Rangement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']]
			],
			'une ligne retirée' => [
				'first' => [['zzTest Accueil et émargement', 3, 'zzTest Accueil et émargement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']],
				'second' => [['zzTest Accueil et émargement', 3, 'zzTest Accueil et émargement'], ['zzTest Rangement', 2, 'zzTest Rangement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']]
			]
		];

		foreach($changes as $change => ['first' => $first, 'second' => $second]) {

			$opened = $this->opened($eStructure);

			// Le premier onglet enregistre avec la case, qui pose les postes de la ligne ajoutée : un
			// inscrit à chacun, que le report du second retirerait.
			$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, $first, TRUE), $change.', le premier onglet enregistre');

			foreach(DutyLib::getByDistribution($eDistribution) as $eDuty) {

				if(VolunteerLib::countByDuty($eDuty) === 0) {
					$this->signupCustomer($eDuty, $this->customer($eStructure, 'zzRename '.$eDuty['id'], NULL));
				}

			}

			$template = $this->template($eStructure);
			$duties = $this->duties($cDistribution);
			$dutyIds = DutyLib::getByDistribution($eDistribution)->getIds();

			foreach([FALSE, TRUE] as $report) {

				$this->assertEquals([\FailAction::class, 'Duty::listChanged'], $this->post($eStructure, $second, $report, $opened), $change.', le second onglet est refusé'.($report ? ' avec la case' : ' sans la case'));

				$this->assertEquals($template, $this->template($eStructure), $change.', la liste du collectif reste celle du premier');
				$this->assertEquals($duties, $this->duties($cDistribution), $change.', les postes à venir et leurs inscrits restent ceux du premier');

			}

			$this->assertEquals($dutyIds, DutyLib::getByDistribution($eDistribution)->getIds(), $change.', aucun poste n\'est retiré ni recréé');

		}

		// Le second onglet rouvert : son envoi passe.
		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, [['zzTest Accueil et émargement', 2, 'zzTest Accueil et émargement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']], TRUE), 'un formulaire rouvert enregistre');

	}

	/**
	 * Un formulaire ouvert avant la mise en production de l'empreinte ne poste ni empreinte ni ancien
	 * nom : il prendrait un nom changé pour une ligne retirée et une ligne ajoutée, et son report
	 * retirerait le poste avec son inscrit. Il est refusé, même sur une liste que personne n'a changée
	 * depuis qu'il est ouvert.
	 */
	public function testAFormWithoutFingerprintIsRefusedAndWritesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution, $dutyIds] = $this->scene([['zzTest Accueil', 2], ['zzTest Rangement', 1]]);

		$template = $this->template($eStructure);
		$duties = $this->duties($cDistribution);

		foreach([FALSE, TRUE] as $report) {

			$input = $this->input($eStructure, [['zzTest Accueil et émargement', 2], ['zzTest Rangement', 1]], $report, NULL);
			unset($input['fingerprint'], $input['previous']);

			$this->assertEquals([\FailAction::class, 'Duty::listChanged'], $this->executePage('amap/configuration:doUpdateDuties', $input), 'un formulaire sans empreinte est refusé'.($report ? ' avec la case' : ' sans la case'));

			$this->assertEquals($template, $this->template($eStructure), 'la liste du collectif ne change pas');
			$this->assertEquals($duties, $this->duties($cDistribution), 'les postes à venir gardent leur nom et leurs inscrits');

		}

		$this->assertEquals($dutyIds, DutyLib::getByDistribution($eDistribution)->getIds(), 'aucun poste n\'est retiré ni recréé');

	}

	/**
	 * Le formulaire rendu par l'enregistrement remplace celui de la page sans rechargement : son second
	 * envoi passe, avec ou sans la case.
	 */
	public function testTheSavedFormSavesAgainWithoutReloading(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eDistribution] = $this->scene([['zzTest Accueil', 2]]);

		$fingerprint = $this->answered($eStructure, [['zzTest Accueil', 2, 'zzTest Accueil'], ['zzTest Vaisselle', 1]], FALSE);

		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, [['zzTest Accueil et émargement', 2, 'zzTest Accueil'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']], TRUE, $fingerprint), 'le second envoi passe');
		$this->assertEquals(['zzTest Accueil et émargement:2:1', 'zzTest Vaisselle:1:0'], $this->duties($cDistribution)[$eDistribution['id']], 'et s\'écrit');

		$fingerprint = $this->answered($eStructure, [['zzTest Accueil et émargement', 3, 'zzTest Accueil et émargement'], ['zzTest Vaisselle', 1, 'zzTest Vaisselle']], TRUE);

		$this->assertEquals([\ViewAction::class, NULL], $this->post($eStructure, [['zzTest Accueil', 3, 'zzTest Accueil et émargement']], FALSE, $fingerprint), 'après un envoi avec la case aussi');
		$this->assertEquals(['zzTest Accueil:3:1', 'zzTest Vaisselle:1:0'], $this->duties($cDistribution)[$eDistribution['id']], 'qui s\'écrit, la case n\'étant pas cochée la seconde fois');

	}

	/** L'empreinte que porte le formulaire ouvert à cet instant. */
	private function opened(\structure\Structure $eStructure): string {

		$this->forgetSeed();

		return DutyLib::getFingerprint(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure));

	}

	/** La liste du collectif telle qu'enregistrée. */
	private function template(\structure\Structure $eStructure): array {

		$this->forgetSeed();

		return DutyLib::getTemplate(ConfigurationLib::readByStructure($eStructure), DutyLib::getPoints($eStructure));

	}

	public function testTheFormPostsTheNameEachLineOpenedWith(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$cDistribution = $this->season($eStructure);

		$this->post($eStructure, [['zzTest Accueil', 2]], TRUE);

		$this->forgetSeed();

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$cPoint = DutyLib::getPoints($eStructure);
		$duties = DutyLib::getTemplate($eConfiguration, $cPoint);

		// Le champ caché porte le contrat du renommage, que l'œil ne voit pas : sans lui, le serveur
		// prend un nom changé pour une ligne retirée et une ligne ajoutée.
		$html = new ConfigurationUi()->getDutyListForm($eConfiguration, $duties, DutyLib::groupTemplate($duties, $cPoint), DutyLib::getFingerprint($eConfiguration, $cPoint), $cDistribution->count(), DutyLib::countByDistributions($cDistribution));

		$this->assertEquals(1, preg_match('/<input[^>]*name="previous\[0\]"[^>]*value="zzTest Accueil"/', $html), 'une ligne enregistrée poste le nom qu\'elle avait à l\'ouverture');
		$this->assertEquals(1, preg_match('/<input[^>]*name="fingerprint"[^>]*value="'.$this->opened($eStructure).'"/', $html), 'et le formulaire, l\'empreinte de la liste qu\'il montre');

		$template = substr($html, strpos($html, '<template id="amap-duty-template">'));

		$this->assertFalse(str_contains($template, 'previous['), 'une ligne ajoutée n\'en poste aucun');

	}

}
?>
