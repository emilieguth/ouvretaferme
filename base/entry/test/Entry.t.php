<?php
namespace entry;

/**
 * Les deux routes du champ, jouées comme des requêtes : la lecture, l'écriture qui relit la phrase
 * côté serveur, et le refus à qui ne peut écrire aucune intention.
 */
class EntryTest extends EntryFixtureTest {

	private function getInput(string $query): array {

		return [
			'structure' => $this->eStructure['id'],
			'prefix' => 'Récolte '.$this->getPlant()['name'],
			'query' => $query,
		];

	}

	public function testRead(): void {

		$this->createCultivationInPhase(TRUE);

		$action = $this->executePageAction('entry/entry:read', $this->getInput('12 kg'));

		$this->assertTrue($action instanceof \ViewAction, 'la lecture rend sa vue');

	}

	/**
	 * La lecture dit si le mot en cours de frappe n'est pris que pour un début de mot, que le champ laisse
	 * alors sans espace derrière lui quand un choix réécrit la phrase (`EntryLib::isTypingPrefix()`).
	 */
	public function testTypingPrefix(): void {

		$this->createCultivationInPhase(TRUE);

		$cases = [
			'4 p' => TRUE,
			'4 kg hi' => TRUE,
			'4 kg' => FALSE,
			'4 pièces' => FALSE,
			'4' => FALSE,
			'4 p ' => FALSE,
			'4 kg 1 h' => FALSE,
			'4 kg 1 he' => TRUE,
			'4 kg 3' => TRUE,
		];

		foreach($cases as $rest => $prefix) {
			$this->assertEquals($prefix, $this->read($this->getText($rest))['typingPrefix'], '« '.$rest.' »');
		}

		$this->assertFalse($this->read('récolte b')['typingPrefix'], 'avant l\'espèce, « b » en cherche une');

	}

	public function testWrite(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$action = $this->executePageAction('entry/entry:doWrite', $this->getInput('12 kg'));

		$this->assertTrue($action instanceof \ViewAction, 'l\'écriture rend ses instructions sans recharger la page');
		$this->assertEquals(12.0, (float)$this->getHarvest($eCultivation)->first()['harvest']);

	}

	/**
	 * Une phrase incomplète ne s'écrit pas, quoi que le client envoie.
	 */
	public function testWriteIncomplete(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$action = $this->executePageAction('entry/entry:doWrite', $this->getInput(''));

		$this->assertTrue($action instanceof \FailAction, 'une phrase sans quantité est refusée');
		$this->assertEquals(0, $this->getHarvest($eCultivation)->count());

	}

	/**
	 * Les intentions que les mots en attente commencent, parmi celles que le membre peut écrire.
	 */
	public function testIntentions(): void {

		$this->assertEquals(['harvest', 'time', 'done', 'intervention', 'sale'], EntryLib::findIntentions($this->eStructure, NULL));

		// Le justificatif se dépose sur son écran, que la vignette du « + » ouvre (décidé le 2026-11-16) : ses mots ne lisent rien.
		foreach(['justificatif', 'facture', 'ticket'] as $word) {
			$this->assertEquals([], EntryLib::findIntentions($this->eStructure, $word), "« ".$word." » ne pose aucune intention");
		}

		$this->assertEquals(['intervention'], EntryLib::findIntentions($this->eStructure, 'inter'));
		$this->assertEquals(['sale'], EntryLib::findIntentions($this->eStructure, 'ven'));
		$this->assertEquals(['harvest'], EntryLib::findIntentions($this->eStructure, 'rec'));
		$this->assertEquals(['done'], EntryLib::findIntentions($this->eStructure, 'fin'));
		$this->assertEquals(['harvest'], EntryLib::findIntentions($this->eStructure, 'Réc'));
		$this->assertEquals(['time'], EntryLib::findIntentions($this->eStructure, 'tem'));
		$this->assertEquals([], EntryLib::findIntentions($this->eStructure, 'semis'));

	}

	/**
	 * Le champ ne dépend ni du tableau de bord ni de l'offre : l'accueil fermé, il lit et il écrit.
	 */
	public function testWithoutDashboard(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$enabled = \dashboard\DashboardSetting::$enabled;
		\dashboard\DashboardSetting::$enabled = fn(\structure\Structure $eStructure) => FALSE;

		try {

			$this->assertFalse(\dashboard\DashboardSetting::isEnabled($this->eStructure), 'l\'accueil de la structure est fermé');

			$action = $this->executePageAction('entry/entry:read', $this->getInput('12 kg'));
			$this->assertTrue($action instanceof \ViewAction, 'la lecture rend sa vue sans l\'accueil');

			$action = $this->executePageAction('entry/entry:doWrite', $this->getInput('12 kg'));
			$this->assertTrue($action instanceof \ViewAction, 'l\'écriture rend sa vue sans l\'accueil');
			$this->assertEquals(12.0, (float)$this->getHarvest($eCultivation)->first()['harvest'], 'la récolte est écrite sans l\'accueil');

		} finally {
			\dashboard\DashboardSetting::$enabled = $enabled;
		}

	}

	/**
	 * Une AMAP n'a aucune intention, même pour son administrateur qui tient tous les droits de rôle : la même structure,
	 * lue comme une ferme, en a, ce qui prouve que le refus vient du type.
	 */
	public function testAmapHasNoIntention(): void {

		$this->assertTrue(EntryLib::getAllowed($this->eStructure) !== [], 'la structure du décor n\'a aucune intention');

		$eStructureAmap = clone $this->eStructure;
		$eStructureAmap['type'] = \structure\Structure::AMAP;

		$this->assertEquals([], EntryLib::getAllowed($eStructureAmap), 'une AMAP a des intentions');

	}

	/**
	 * Ce que poste la case d'un jour de récolte (`EntryUi::getHarvestCell()`), sans préfixe : la case ne lit que
	 * la récolte.
	 */
	private function getCellInput(\series\Cultivation $eCultivation, string $query): array {

		return [
			'structure' => $this->eStructure['id'],
			'cell' => [
				'cultivation' => (string)$eCultivation['id'],
				'date' => \Clock::date(),
				'variety' => '',
				'harvestSize' => '',
			],
			'query' => $query,
		];

	}

	/**
	 * La case d'un jour de récolte lit, écrit, et son « Annuler » défait l'écriture (V49, production le 23/10,
	 * « Data does not exist » sur chaque frappe hors de la 7).
	 */
	public function testHarvestCell(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$input = $this->getCellInput($eCultivation, '12 kg');

		$action = $this->executePageAction('entry/entry:read', $input);
		$this->assertTrue($action instanceof \ViewAction, 'la case ne lit pas');

		$action = $this->executePageAction('entry/entry:doWrite', $input);
		$this->assertTrue($action instanceof \ViewAction, 'la case n\'écrit pas');
		$this->assertEquals(12.0, (float)$this->getHarvest($eCultivation)->first()['harvest'], 'la récolte de la case n\'est pas écrite');

		// La vue rend le ticket dans la pastille, et l'action ne l'expose pas autrement.
		$undo = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->reading['undo'];

		$action = $this->executePageAction('entry/entry:doCancel', [
			'structure' => $this->eStructure['id'],
			'intention' => $undo['intention'],
			'ticket' => $undo['ticket'],
		]);

		$this->assertTrue($action instanceof \ViewAction, 'l\'annulation de la case est refusée');
		$this->assertEquals(0, $this->getHarvest($eCultivation)->count(), 'l\'annulation ne défait pas la récolte de la case');

	}

	/**
	 * Un temps seul tapé dans la case s'annule par son propre ticket, celui de l'intention du temps : l'annulation
	 * de la case ne se borne donc pas à la récolte.
	 */
	public function testHarvestCellTime(): void {

		$eCultivation = $this->createCultivationInPhase(TRUE);

		$action = $this->executePageAction('entry/entry:doWrite', $this->getCellInput($eCultivation, '30 min'));
		$this->assertTrue($action instanceof \ViewAction, 'le temps seul de la case ne s\'écrit pas');
		$this->assertEquals(0.5, $this->getTime($eCultivation), 'la demi-heure de la case n\'est pas écrite');

		// La vue rend le ticket dans la pastille, et l'action ne l'expose pas autrement.
		$undo = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->reading['undo'];

		$this->assertEquals('time', $undo['intention'], 'le temps seul ne s\'annule pas par l\'intention du temps');

		$action = $this->executePageAction('entry/entry:doCancel', [
			'structure' => $this->eStructure['id'],
			'intention' => $undo['intention'],
			'ticket' => $undo['ticket'],
		]);

		$this->assertTrue($action instanceof \ViewAction, 'l\'annulation du temps de la case est refusée');
		$this->assertEquals(0.0, $this->getTime($eCultivation), 'l\'annulation ne défait pas le temps de la case');

	}

	private function getTime(\series\Cultivation $eCultivation): float {

		return (float)\series\Timesheet::model()
			->select(['time'])
			->whereCultivation($eCultivation)
			->getCollection()
			->sum('time');

	}

	/**
	 * Un membre sans le planning complet ne lit rien : la lecture montre ce que seul le planning montre.
	 */
	public function testRight(): void {

		$this->createCultivationInPhase(TRUE);

		$eUser = new \user\User();

		foreach(\structure\MemberLib::getByStructure($this->eStructure, index: NULL) as $eMember) {

			if($eMember['role']->notEmpty() and $eMember->isRole('planning', \structure\Role::FULL) === FALSE) {
				$eUser = $eMember['user'];
				break;
			}

		}

		if($this->assertTrue($eUser->notEmpty(), 'la structure '.static::STRUCTURE.' a un membre sans le planning complet') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);

		try {

			foreach(['entry/entry:read', 'entry/entry:doWrite', 'entry/entry:doCancel'] as $path) {
				$action = $this->executePageAction($path, $this->getInput('12 kg'));
				$this->assertTrue($action instanceof \NotAllowedAction, $path.' sans le planning complet');
			}

		} finally {
			\user\ConnectionLib::setOnline($this->getMember());
		}

	}

	/**
	 * Un nom qui porte une liaison, tapé en partie après elle (HN-B67) : « zzchou de b » cherche encore Zzchou de
	 * bruxelles, que la liste de la lecture propose, au lieu d'un refus d'objet. Le moteur lit la phrase sans ses
	 * liaisons, et le nom se compare donc aussi sans les siennes.
	 */
	public function testLinkedNameTyped(): void {

		$this->setClockInSeason();

		$ePlantLinked = $this->createPlant('Zzchou de bruxelles');
		$ePlantShort = $this->createPlant('Zzchou blanc');

		foreach([$ePlantLinked, $ePlantShort] as $ePlant) {
			$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlant['name']), $ePlant), TRUE);
		}

		$cases = [
			'zzchou de b' => [$ePlantLinked['id'], $ePlantShort['id']],
			'zzchou de bru' => [$ePlantLinked['id']],
			'zzchou de bruxelles' => [$ePlantLinked['id']],
			// La liaison en frappe reste un début de mot, comme « des » de Désherbage.
			'zzchou d' => [$ePlantLinked['id']],
			'zzchou de' => [$ePlantLinked['id']],
		];

		foreach($cases as $typed => $expected) {

			$action = $this->executePageAction('entry/entry:read', [
				'structure' => $this->eStructure['id'],
				'query' => 'récolte '.$typed,
			]);

			if($this->assertTrue($action instanceof \ViewAction, '« '.$typed.' » se lit') === FALSE) {
				continue;
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertEquals(NULL, $data->reading['refusal'], '« '.$typed.' » ne se refuse pas');

			$listed = array_values(array_intersect($data->cElement->getIds(), [$ePlantLinked['id'], $ePlantShort['id']]));
			sort($listed);
			sort($expected);

			$this->assertEquals($expected, $listed, '« '.$typed.' » propose ce qu\'il commence');

		}

	}

	/**
	 * Une espèce dite en entier ne se lit pas quand les mots qui la suivent, liaisons comprises, continuent le nom
	 * d'une autre (`IntentionLib::isContinued()`) : la liste propose celles qu'ils commencent, et la quantité
	 * reste derrière le choix, y compris derrière une liaison seule : « pomme de 3 kg » ne propose que Pomme de terre,
	 * comme à la vente.
	 */
	public function testLinkedNameContinued(): void {

		$this->setClockInSeason();

		$ePlantShort = $this->createPlant('Zzpomme');
		$cPlant = [$ePlantShort];

		foreach([' de terre', ' d\'api', ' de terre de garde'] as $suffix) {

			$ePlant = new \plant\Plant([
				'name' => $ePlantShort['name'].$suffix,
				'structure' => $this->eStructure,
				'cycle' => \plant\Plant::ANNUAL,
			]);

			// Sans `build()` : le formulaire d'espèce vérifierait le nom et le cycle, que le décor fixe pour que le
			// nom court en commence deux autres.
			\plant\PlantLib::create($ePlant);

			$cPlant[] = $ePlant;

		}

		[, $ePlantEarth, $ePlantApi, $ePlantKeeping] = $cPlant;

		foreach($cPlant as $ePlant) {
			$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlant['name']), $ePlant), TRUE);
		}

		$short = mb_strtolower($ePlantShort['name']);

		$cases = [
			'de t' => [new \plant\Plant(), [$ePlantEarth, $ePlantKeeping]],
			'd\'a' => [new \plant\Plant(), [$ePlantApi]],
			'de' => [new \plant\Plant(), [$ePlantEarth, $ePlantKeeping]],
			'de t 3 kg' => [new \plant\Plant(), [$ePlantEarth, $ePlantKeeping]],
			'd\'a 3 kg' => [new \plant\Plant(), [$ePlantApi]],
			'de 3 kg' => [new \plant\Plant(), [$ePlantEarth, $ePlantKeeping]],
			'de 3 k' => [new \plant\Plant(), [$ePlantEarth, $ePlantKeeping]],
			'3 kg' => [$ePlantShort, $cPlant],
			'de terre 3 kg' => [$ePlantEarth, $cPlant],
			'de terre de 3 kg' => [new \plant\Plant(), [$ePlantKeeping]],
		];

		// Une liaison devant une date est celle de la date, sous ses deux formes.
		$yesterday = \Clock::shift('-1 DAY');
		$month = array_search((int)date('n', $yesterday), \entry\DateComplementLib::MONTHS, TRUE);

		foreach(['de '.date('d/m', $yesterday).' 3 kg', 'de '.date('j', $yesterday).' '.$month.' 3 kg'] as $typed) {
			$cases[$typed] = [$ePlantShort, $cPlant];
		}

		// Le mois en cours de frappe aussi.
		$cases['de '.date('j', $yesterday).' '.mb_substr($month, 0, 3)] = [$ePlantShort, $cPlant];

		foreach($cases as $typed => [$ePlantRead, $cPlantListed]) {

			$action = $this->executePageAction('entry/entry:read', [
				'structure' => $this->eStructure['id'],
				'query' => 'récolte '.$short.' '.$typed,
			]);

			if($this->assertTrue($action instanceof \ViewAction, '« '.$typed.' » se lit') === FALSE) {
				continue;
			}

			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

			$this->assertEquals(NULL, $data->reading['refusal'], '« '.$typed.' » ne se refuse pas');
			$this->assertTrue($ePlantRead->is($data->reading['object']), '« '.$typed.' » lit l\'espèce qu\'il dit en entier, et elle seule');

			$idsListed = array_map(fn(\plant\Plant $ePlant) => $ePlant['id'], $cPlantListed);
			$idsAll = array_map(fn(\plant\Plant $ePlant) => $ePlant['id'], $cPlant);

			$listed = array_values(array_intersect($data->cElement->getIds(), $idsAll));
			sort($listed);
			sort($idsListed);

			$this->assertEquals($idsListed, $listed, '« '.$typed.' » propose les espèces qu\'il commence');

		}

	}

	/**
	 * Une espèce sans série dite en entier ne manque pas quand les mots qui la suivent continuent le nom d'une
	 * espèce de la saison (`HarvestIntentionLib::getMissing()`) : la phrase ne propose pas de lui créer une série.
	 */
	public function testLinkedNameContinuedMissing(): void {

		$this->setClockInSeason();

		$ePlantShort = $this->createPlant('Zzpomme');

		$ePlantEarth = new \plant\Plant([
			'name' => $ePlantShort['name'].' de terre',
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans `build()` : le formulaire d'espèce vérifierait le nom et le cycle, que le décor fixe pour que le nom
		// court commence l'autre.
		\plant\PlantLib::create($ePlantEarth);

		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantEarth['name']), $ePlantEarth), FALSE);

		$short = 'récolte '.mb_strtolower($ePlantShort['name']);

		$this->assertEquals(NULL, $this->read($short.' de t 3 kg')['refusal'], 'la suite du nom cherche l\'espèce de la saison');
		$this->assertEquals(NULL, $this->read($short.' de 3 kg')['refusal'], 'une liaison seule aussi');
		$refusal = $this->read($short.' 3 kg')['refusal'];

		$this->assertEquals(['noSeries', $ePlantShort['id']], [$refusal['reason'], $refusal['object']['id']], 'le nom seul manque encore sa série');

		$refusal = $this->read($short.' de '.date('d/m', \Clock::shift('-1 DAY')).' 3 kg')['refusal'];
		$this->assertEquals(['noSeries', $ePlantShort['id']], [$refusal['reason'], $refusal['object']['id']], 'une liaison devant une date est celle de la date');

	}

	/**
	 * La suite d'un nom se cherche parmi toutes les espèces de la structure, proposées ou non
	 * (`HarvestIntentionLib::readObject()`) : une espèce sans série dite en entier derrière le nom court d'une
	 * espèce de la saison est celle qui manque sa série.
	 */
	public function testLinkedNameContinuedUnoffered(): void {

		$this->setClockInSeason();

		$ePlantShort = $this->createPlant('Zzchou');

		$ePlantLinked = new \plant\Plant([
			'name' => $ePlantShort['name'].' de bruxelles',
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans `build()` : le formulaire d'espèce vérifierait le nom et le cycle, que le décor fixe pour que le nom
		// court commence l'autre.
		\plant\PlantLib::create($ePlantLinked);

		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantShort['name']), $ePlantShort), TRUE);

		$short = 'récolte '.mb_strtolower($ePlantShort['name']);

		$refusal = $this->read($short.' de bruxelles 3 kg')['refusal'];
		$this->assertEquals(['noSeries', $ePlantLinked['id']], [$refusal['reason'], $refusal['object']['id']], 'le nom plus long, sans série, est celui qui manque');

		foreach(['d', 'de', 'de br'] as $typed) {
			$refusal = $this->read($short.' '.$typed)['refusal'];
			$this->assertEquals(['noSeries', $ePlantLinked['id']], [$refusal['reason'], $refusal['object']['id']], '« '.$typed.' » dit déjà que le nom plus long manque');
		}

		$refusal = $this->read($short.' de 3 k')['refusal'];
		$this->assertEquals(['noSeries', $ePlantLinked['id']], [$refusal['reason'] ?? NULL, $refusal['object']['id'] ?? NULL], 'l\'unité en frappe dit le même refus que la phrase entière');

		$this->assertTrue($ePlantShort->is($this->read($short.' 3 kg')['object']), 'le nom court suivi de sa quantité se lit');

		// Une suite qui commence deux espèces sans série ne dit pas laquelle manque : le nom court se lit.
		$ePlantOther = new \plant\Plant([
			'name' => $ePlantShort['name'].' de milan',
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans `build()`, comme plus haut.
		\plant\PlantLib::create($ePlantOther);

		foreach(['de', 'de 3 kg'] as $typed) {
			$this->assertTrue($ePlantShort->is($this->read($short.' '.$typed)['object']), '« '.$typed.' » commence deux espèces sans série, le nom court se lit');
		}

		$refusal = $this->read($short.' de br')['refusal'];
		$this->assertEquals(['noSeries', $ePlantLinked['id']], [$refusal['reason'], $refusal['object']['id']], '« de br » ne commence plus que '.$ePlantLinked['name']);

		// Une suite qui en commence une autre se lit par son nom entier.
		$ePlantNested = new \plant\Plant([
			'name' => $ePlantLinked['name'].' nain',
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans `build()`, comme plus haut.
		\plant\PlantLib::create($ePlantNested);

		$refusal = $this->read($short.' de bruxelles 3 kg')['refusal'];
		$this->assertEquals(['noSeries', $ePlantLinked['id']], [$refusal['reason'] ?? NULL, $refusal['object']['id'] ?? NULL], 'le nom entier de '.$ePlantLinked['name'].' le nomme, malgré '.$ePlantNested['name']);

		// Le verbe en frappe a quitté les mots de la phrase : la relecture de l'unité ne le cherche pas parmi eux.
		$warnings = \dev\TestLib::$warnings;
		$this->read('zzinconnu récolte');
		$this->assertEquals($warnings, \dev\TestLib::$warnings, 'le verbe en frappe ne lève aucun avertissement');

	}

	/**
	 * La frappe vers une espèce sans série, quand d'autres sans série commencent pareil, dit à chaque lettre celle
	 * que les mots désignent (HN-B77) : la suite que les autres prolongent, « pomme de t » Pomme de terre face à
	 * Pomme de terre nouvelle, ou l'espèce courte quand les suites divergent, « potiron d » Potiron face à Potiron
	 * de nice et Potiron de milan, jusqu'à ce que les mots en désignent une.
	 */
	public function testLinkedNameDesignated(): void {

		$this->setClockInSeason();

		$createLinked = function(string $name): \plant\Plant {

			$ePlantLinked = new \plant\Plant([
				'name' => $name,
				'structure' => $this->eStructure,
				'cycle' => \plant\Plant::ANNUAL,
			]);

			// Sans `build()` : le formulaire d'espèce vérifierait le nom et le cycle, que le décor fixe pour que le
			// nom d'une autre espèce le commence ou le porte.
			\plant\PlantLib::create($ePlantLinked);

			return $ePlantLinked;

		};

		$assertMissing = function(string $text, \plant\Plant $ePlant): void {
			$refusal = $this->read($text)['refusal'];
			$this->assertEquals(['noSeries', $ePlant['id']], [$refusal['reason'] ?? NULL, $refusal['object']['id'] ?? NULL], '« '.$text.' » dit que '.$ePlant['name'].' manque');
		};

		// Suites emboîtées, derrière une espèce proposée.
		$ePlantApple = $this->createPlant('Zzpomme');
		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantApple['name']), $ePlantApple), TRUE);

		$ePlantEarth = $createLinked($ePlantApple['name'].' de terre');
		$ePlantEarthNew = $createLinked($ePlantEarth['name'].' nouvelle');

		$apple = 'récolte '.mb_strtolower($ePlantApple['name']);

		foreach(['de t', 'de terre', 'de terre 3 kg'] as $typed) {
			$assertMissing($apple.' '.$typed, $ePlantEarth);
		}

		foreach(['de terre n', 'de terre nouvelle 3 kg'] as $typed) {
			$assertMissing($apple.' '.$typed, $ePlantEarthNew);
		}

		// Suites qui divergent, derrière une espèce sans série.
		$ePlantPumpkin = $this->createPlant('Zzpotiron');
		$ePlantNice = $createLinked($ePlantPumpkin['name'].' de nice');
		$createLinked($ePlantPumpkin['name'].' de milan');

		$pumpkin = 'récolte '.mb_strtolower($ePlantPumpkin['name']);

		foreach(['d', 'de', 'de 3 kg'] as $typed) {
			$assertMissing($pumpkin.' '.$typed, $ePlantPumpkin);
		}

		foreach(['de n', 'de nice 3 kg'] as $typed) {
			$assertMissing($pumpkin.' '.$typed, $ePlantNice);
		}

		// Une espèce qui porte le nom en son milieu ne le continue pas.
		$createLinked('Grosse '.$ePlantPumpkin['name'].' de nice');

		$assertMissing($pumpkin.' de n', $ePlantNice);

		// Une suite qui commence pareil sans prolonger le nom mot pour mot diverge : « de n » ne désigne plus rien.
		$createLinked($ePlantPumpkin['name'].' de nicette');

		$assertMissing($pumpkin.' de n', $ePlantPumpkin);
		$assertMissing($pumpkin.' de nice 3 kg', $ePlantNice);

		// Derrière une espèce proposée, de même, et seule, l'espèce qui porte le nom en son milieu est celle que la
		// suite désigne.
		$ePlantMelon = $this->createPlant('Zzmelon');
		$this->setPhase($this->createCultivation($this->createSeries('Série '.$ePlantMelon['name']), $ePlantMelon), TRUE);

		$ePlantMelonLarge = $createLinked('Grosse '.$ePlantMelon['name'].' de nice');

		$melon = 'récolte '.mb_strtolower($ePlantMelon['name']);

		$assertMissing($melon.' de nice 3 kg', $ePlantMelonLarge);

		$ePlantMelonNice = $createLinked($ePlantMelon['name'].' de nice');

		$assertMissing($melon.' de n', $ePlantMelonNice);

		$ePlantGourd = $this->createPlant('Zzcitrouille');
		$ePlantPumpkinLargeAlone = $createLinked('Grosse '.$ePlantGourd['name'].' de nice');

		$assertMissing('récolte '.mb_strtolower($ePlantGourd['name']).' de nice 3 kg', $ePlantPumpkinLargeAlone);

		// Un nom que rien ne suit peut encore en commencer un autre qui ne le continue pas mot pour mot : « courge »
		// ne dit pas que Courge manque, Courgette restant possible.
		$ePlantSquash = $this->createPlant('Zzcourge');
		$createLinked($ePlantSquash['name'].'tte');

		$this->assertEquals(NULL, $this->read('récolte '.mb_strtolower($ePlantSquash['name']))['refusal']['object'] ?? NULL, 'le nom en frappe ne dit pas qu\'il manque');

	}

	/**
	 * Une espèce sans série qui continue le nom d'une espèce proposée ne prend pas la place d'une variété de
	 * celle-ci : « tomate cerise noire 3 kg » récolte Tomate, variété Cerise noire, même quand Tomate cerise existe
	 * sans série, comme avant HN-B76 (décidé le 2026-10-31). Le refus ne vaut que sans lecture qui s'enregistre.
	 */
	public function testLinkedNameVariety(): void {

		$this->setClockInSeason();

		$ePlantShort = $this->createPlant('Zztomate');
		$eCultivation = $this->createCultivation($this->createSeries('Série '.$ePlantShort['name']), $ePlantShort);
		$this->setPhase($eCultivation, TRUE);

		$ePlantLonger = new \plant\Plant([
			'name' => $ePlantShort['name'].' cerise',
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans `build()` : le formulaire d'espèce vérifierait le nom et le cycle, que le décor fixe pour que le nom
		// court commence l'autre.
		\plant\PlantLib::create($ePlantLonger);

		$eVariety = new \plant\Variety([
			'name' => 'Cerise noire',
			'structure' => $this->eStructure,
			'plant' => $ePlantShort,
			'supplierSeed' => new \work\Supplier(),
			'supplierPlant' => new \work\Supplier(),
		]);

		// Sans `build()` : le formulaire de variété vérifierait ses fournisseurs, que le décor laisse vides.
		\plant\VarietyLib::create($eVariety);

		$this->createSlice($eCultivation, $eVariety);

		$short = 'récolte '.mb_strtolower($ePlantShort['name']);

		$reading = $this->read($short.' cerise noire 3 kg');
		$this->assertTrue($ePlantShort->is($reading['object']), 'la variété de l\'espèce proposée se lit avec elle');
		$this->assertTrue($eVariety->is($reading['couple']['eVariety']), 'variété comprise');
		$this->assertEquals(NULL, $reading['refusal'], 'sans refus');

		// Les parts qui disent la variété se lisent une fois, pour garder l'espèce puis pour lire sa variété : autant
		// de requêtes que pour une variété qu'aucun nom d'espèce ne concurrence.
		$eVarietyOther = new \plant\Variety([
			'name' => 'Rose',
			'structure' => $this->eStructure,
			'plant' => $ePlantShort,
			'supplierSeed' => new \work\Supplier(),
			'supplierPlant' => new \work\Supplier(),
		]);

		// Sans `build()`, comme plus haut.
		\plant\VarietyLib::create($eVarietyOther);

		$this->createSlice($eCultivation, $eVarietyOther);

		$queriesLonger = $this->countQueries(fn() => $this->read($short.' cerise noire 3 kg'));
		$queriesPlain = $this->countQueries(fn() => $this->read($short.' rose 3 kg'));
		$this->assertEquals($queriesPlain, $queriesLonger, 'pas une requête de plus que sans le nom plus long');

		$this->assertTrue($ePlantShort->is($this->read($short.' cerise n')['object']), 'la variété en frappe garde l\'espèce proposée');

		// Une variété qui porte une liaison se lit sans elle, comme `readQualifiers()` la lit.
		$ePlantHeart = new \plant\Plant([
			'name' => $ePlantShort['name'].' coeur',
			'structure' => $this->eStructure,
			'cycle' => \plant\Plant::ANNUAL,
		]);

		// Sans `build()`, comme plus haut.
		\plant\PlantLib::create($ePlantHeart);

		$eVarietyHeart = new \plant\Variety([
			'name' => 'Coeur de boeuf',
			'structure' => $this->eStructure,
			'plant' => $ePlantShort,
			'supplierSeed' => new \work\Supplier(),
			'supplierPlant' => new \work\Supplier(),
		]);

		// Sans `build()`, comme plus haut.
		\plant\VarietyLib::create($eVarietyHeart);

		$this->createSlice($eCultivation, $eVarietyHeart);

		$reading = $this->read($short.' coeur de boeuf 3 kg');
		$this->assertTrue($ePlantShort->is($reading['object']), 'la variété à liaison garde l\'espèce proposée');
		$this->assertTrue($eVarietyHeart->is($reading['couple']['eVariety']), 'variété à liaison comprise');

		$refusal = $this->read($short.' cerise 3 kg')['refusal'];
		$this->assertEquals(['noSeries', $ePlantLonger['id']], [$refusal['reason'] ?? NULL, $refusal['object']['id'] ?? NULL], 'sans variété dite, c\'est l\'espèce plus longue qui manque');

	}

}
?>
