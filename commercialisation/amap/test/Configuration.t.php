<?php
namespace amap;

/**
 * La ligne de réglages qu'une AMAP reçoit à sa création, et qu'elle est seule à recevoir.
 *
 * Ce qui s'y prouve :
 *
 * 1. `/demarrer/amap` finit par `StructureLib::create()`, qui pose une et une seule ligne
 *    `amapConfiguration` aux défauts du schéma : la fixture a été semée par ce chemin ;
 * 2. une ferme créée par le même chemin n'en reçoit aucune ;
 * 3. `UNIQUE(amap)` refuse une seconde ligne ;
 * 4. un nom avec apostrophe, accent et emoji traverse `build()` intact (CL-51) ;
 * 5. chaque interrupteur du formulaire d'adhésion n'écrit que son champ, poste l'état voulu, tient
 *    quand un second le suit, et refuse un champ hors de la liste fermée.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Aucune structure n'est insérée
 * ici : `StructureLib::create()` crée une base `structure_<id>`, ce qu'aucune transaction n'annule.
 *
 * Décor : celui de `AmapFixtureTest`, qui sème hors transaction ce qui manque et retrouve ce qui est
 * déjà là. Un rechargement de la base de dev n'a donc rien à rejouer à la main.
 *
 * Lancement : dev/test package=amap file=Configuration
 */
class ConfigurationTest extends AmapFixtureTest {

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

	}

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testAmapHasOneConfigurationWithDefaults(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->assertEquals(1, Configuration::model()->whereAmap($eStructure)->count(), 'une AMAP porte une et une seule ligne de réglages');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertTrue($eConfiguration->notEmpty(), 'getByAmap() rend la ligne de l\'AMAP');
		$this->assertEquals($this->amap, $eConfiguration['amap']['id']);

		$this->assertEquals(Configuration::FEATURES_DEFAULT, $eConfiguration['features'], 'une AMAP naît avec ses rappels et sa charte');

		// Les défauts du `.yml`, tels que le modèle engendré les porte
		$this->assertEquals([], $eConfiguration['formFields']);
		$this->assertTrue($eConfiguration['formValidation']);
		$this->assertTrue($eConfiguration['emailMembership']);
		$this->assertEquals(30, $eConfiguration['emailMembershipDays'], 'une AMAP neuve relance 30 jours avant l\'échéance');
		$this->assertEquals(NULL, $eConfiguration['day']);

	}

	/**
	 * La capacité du collectif, qui pèse et n'interdit pas.
	 *
	 * Seul test du fichier sans `assertFixtures()` : le prédicat ne lit aucune ligne, donc aucune
	 * fixture n'a rien à lui apporter.
	 */
	public function testCollectiveFull(): void {

		$eConfiguration = new Configuration(['formCapacity' => NULL]);

		$this->assertFalse($eConfiguration->isCollectiveFull(0), 'sans capacité déclarée, un collectif vide n\'est pas complet');
		$this->assertFalse($eConfiguration->isCollectiveFull(9999), 'sans capacité déclarée, aucun nombre de foyers ne rend complet, une capacité nulle n\'étant pas zéro place');

		$eConfiguration['formCapacity'] = 62;

		$this->assertFalse($eConfiguration->isCollectiveFull(61), 'une place libre, le collectif n\'est pas complet');
		$this->assertTrue($eConfiguration->isCollectiveFull(62), 'le seuil est l\'égalité');
		$this->assertTrue($eConfiguration->isCollectiveFull(63), 'au delà, le collectif reste complet, le dépassement restant possible');

		$eConfiguration['formCapacity'] = 1;

		$this->assertFalse($eConfiguration->isCollectiveFull(0), 'la plus petite capacité que le schéma accepte se comporte comme les autres');
		$this->assertTrue($eConfiguration->isCollectiveFull(1), 'et son seuil est atteint dès le premier foyer');

	}

	public function testProducerHasNoConfiguration(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->producer);

		$this->assertEquals(0, Configuration::model()->whereAmap($eStructure)->count(), 'une ferme ne porte aucune ligne de réglages d\'AMAP');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertTrue($eConfiguration instanceof Configuration, 'un élément vide, jamais NULL');
		$this->assertTrue($eConfiguration->empty());

	}

	public function testUniqueRefusesSecondConfiguration(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		// Le refus annule toute la transaction de la méthode, sans point de sauvegarde, et la suite ne
		// fait que lire.
		$this->declareTransactionClosed();

		try {
			ConfigurationLib::createForStructure($eStructure);
			$this->assertFail('UNIQUE(amap) aurait dû refuser une seconde ligne');
		} catch(\DuplicateException $e) {
			$this->assertPass();
		}

		$this->assertEquals(1, Configuration::model()->whereAmap($eStructure)->count(), 'la ligne d\'origine est seule après le refus');

	}

	/**
	 * CL-51 : le nom de la fixture a traversé `build()` au semis ; ce qui se vérifie ici, c'est
	 * qu'il est arrivé en base tel quel, apostrophe, accent et emoji compris.
	 */
	public function testNameKeepsApostropheAccentAndEmoji(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$this->assertEquals(self::NAME_AMAP, $eStructure['name']);
		$this->assertTrue($eStructure->isAmap());

	}

	/**
	 * La page de démarrage de `structure:start` n'est pas celle d'une AMAP : sa mise en route est le
	 * premier bloc de son tableau de bord. La page reste celle d'une ferme, jamais d'un groupe.
	 *
	 * Le drapeau `hasStart` ne regarde plus une AMAP : il ne se pose à la création que pour un groupe
	 * de formation, ce que contrôle `structure/CommunityFeature`, qui appelle `createForStructure()`.
	 */
	public function testStartPage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->assertFalse($this->getStructure($this->amap)->acceptStartPage(), 'une AMAP n\'a pas la page de démarrage');
		$this->assertTrue($this->getStructure($this->producer)->acceptStartPage(), 'une ferme la garde');

		$eStructureCommunity = new \structure\Structure(['type' => \structure\Structure::COMMUNITY]);
		$this->assertFalse($eStructureCommunity->acceptStartPage(), 'un groupe n\'en a pas');

	}

	/**
	 * Chaque champ facultatif s'ouvre et se ferme par son interrupteur, sans toucher aux deux autres
	 * ni à la capacité, même postée à côté.
	 */
	public function testEachFieldSwitchWritesOnlyItsField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->configureForm(capacity: 12);

		foreach(MembershipRequest::FIELDS as $position => $field) {

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFormField', [
				'amap' => $this->amap,
				'field' => $field,
				'value' => '1',
				'formCapacity' => '40'
			]), $field.' s\'ouvre');

			$this->assertEquals(array_slice(MembershipRequest::FIELDS, 0, $position + 1), ConfigurationLib::readByStructure($eStructure)['formFields'], $field.' rejoint ceux qui sont déjà ouverts');

		}

		foreach(MembershipRequest::FIELDS as $position => $field) {

			$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFormField', [
				'amap' => $this->amap,
				'field' => $field,
				'value' => '0',
				'formCapacity' => '40'
			]), $field.' se ferme');

			$this->assertEquals(array_slice(MembershipRequest::FIELDS, $position + 1), ConfigurationLib::readByStructure($eStructure)['formFields'], $field.' sort seul de la liste');

		}

		$this->assertEquals(12, ConfigurationLib::readByStructure($eStructure)['formCapacity'], 'aucune bascule n\'écrit la capacité');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['formFields'] = [MembershipRequest::FIELD_ADDRESS];

		$this->assertEquals(['on', '0'], self::getSwitch(ConfigurationUi::getFormFieldRow($eConfiguration, MembershipRequest::FIELD_ADDRESS)), 'la rangée que la vue renvoie montre le champ ouvert, et son geste le fermera');
		$this->assertEquals(['off', '1'], self::getSwitch(ConfigurationUi::getFormFieldRow($eConfiguration, MembershipRequest::FIELD_CHARTER)), 'et un champ fermé, que son geste ouvrira');

	}

	/**
	 * L'interrupteur poste l'état voulu, jamais « inverser » : la même requête jouée deux fois laisse
	 * la liste où la première l'a mise.
	 */
	public function testAReplayedSwitchUndoesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->configureForm();

		$input = [
			'amap' => $this->amap,
			'field' => MembershipRequest::FIELD_HOUSEHOLD,
			'value' => '1'
		];

		$this->executePage('amap/configuration:doUpdateFormField', $input);
		$this->executePage('amap/configuration:doUpdateFormField', $input);

		$this->assertEquals([MembershipRequest::FIELD_HOUSEHOLD], ConfigurationLib::readByStructure($eStructure)['formFields'], 'le champ reste ouvert');

	}

	/**
	 * Deux bascules à la suite tiennent toutes les deux.
	 *
	 * La seconde moitié joue deux requêtes rapprochées : chacune a chargé l'élément avant que l'autre
	 * n'écrive. La seconde ne garde la première que si elle relit la liste en base.
	 */
	public function testTwoSwitchesInARowBothHold(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->configureForm();

		foreach([MembershipRequest::FIELD_ADDRESS, MembershipRequest::FIELD_CHARTER] as $field) {

			$this->executePage('amap/configuration:doUpdateFormField', [
				'amap' => $this->amap,
				'field' => $field,
				'value' => '1'
			]);

		}

		$this->assertEquals([MembershipRequest::FIELD_ADDRESS, MembershipRequest::FIELD_CHARTER], ConfigurationLib::readByStructure($eStructure)['formFields'], 'les deux champs basculés à la suite sont ouverts');

		$eConfigurationFirst = ConfigurationLib::readByStructure($eStructure);
		$eConfigurationSecond = ConfigurationLib::readByStructure($eStructure);

		ConfigurationLib::updateFormField($eConfigurationFirst, ['field' => MembershipRequest::FIELD_ADDRESS, 'value' => '0']);
		ConfigurationLib::updateFormField($eConfigurationSecond, ['field' => MembershipRequest::FIELD_HOUSEHOLD, 'value' => '1']);

		$this->assertEquals([MembershipRequest::FIELD_HOUSEHOLD, MembershipRequest::FIELD_CHARTER], ConfigurationLib::readByStructure($eStructure)['formFields'], 'la seconde requête ne repose pas l\'adresse que la première a fermée');

	}

	public function testAForgedFieldIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->configureForm(fields: [MembershipRequest::FIELD_ADDRESS]);

		$this->assertEquals([\FailAction::class, 'Configuration::formFields.toggle'], $this->executePage('amap/configuration:doUpdateFormField', [
			'amap' => $this->amap,
			'field' => 'revenue',
			'value' => '1'
		]), 'un champ hors de la liste fermée est refusé');

		$this->assertTrue(AlertUi::getError('Configuration::formFields.toggle') !== NULL, 'et le refus a son message');

		$this->assertEquals([\FailAction::class, 'Configuration::formFields.toggle'], $this->executePage('amap/configuration:doUpdateFormField', [
			'amap' => $this->amap,
			'field' => MembershipRequest::FIELD_CHARTER
		]), 'une bascule sans état voulu est refusée, et ne ferme rien');

		$this->assertEquals([\FailAction::class, 'Configuration::formFields.toggle'], $this->executePage('amap/configuration:doUpdateFormField', [
			'amap' => $this->amap,
			'field' => MembershipRequest::FIELD_CHARTER,
			'value' => '2'
		]), 'un état autre que 0 ou 1 est refusé, et n\'ouvre rien');

		$this->assertEquals([MembershipRequest::FIELD_ADDRESS], ConfigurationLib::readByStructure($eStructure)['formFields'], 'la liste n\'a bougé sur aucun des trois refus');

		// Sous un gestionnaire d'erreurs : un diagnostic PHP ne fait pas échouer un test, `dev/test`
		// l'imprime dans son cadre et le compteur ne bouge pas.
		$warnings = [];

		set_error_handler(function(int $level, string $message) use (&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		try {
			$action = $this->executePage('amap/configuration:doUpdateFormField', [
				'amap' => $this->amap,
				'field' => [MembershipRequest::FIELD_CHARTER],
				'value' => '1'
			]);
		} finally {
			restore_error_handler();
		}

		$this->assertEquals([\FailAction::class, 'Configuration::formFields.toggle'], $action, 'un champ posté en tableau est refusé');
		$this->assertEquals([], $warnings, 'sans qu\'aucun diagnostic PHP ne parte dans le corps de la réponse');

		$this->assertEquals([MembershipRequest::FIELD_ADDRESS], ConfigurationLib::readByStructure($eStructure)['formFields'], 'et la liste n\'a pas bougé');

	}

	/**
	 * `emailForm` passe par `build()`, et son interrupteur n'écrit que lui.
	 */
	public function testTheEmailSwitchGoesThroughBuild(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->configureForm(fields: [MembershipRequest::FIELD_ADDRESS], capacity: 12);

		$this->assertEquals([\ViewAction::class, NULL], $this->executePage('amap/configuration:doUpdateFormEmail', [
			'amap' => $this->amap,
			'emailForm' => '1',
			'formCapacity' => '40'
		]), 'le bureau demande à être prévenu');

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);

		$this->assertTrue($eConfiguration['emailForm']);
		$this->assertEquals(12, $eConfiguration['formCapacity'], 'sans écrire la capacité postée à côté');
		$this->assertEquals([MembershipRequest::FIELD_ADDRESS], $eConfiguration['formFields'], 'ni les champs');
		$this->assertEquals(['on', '0'], self::getSwitch(ConfigurationUi::getFormEmailRow($eConfiguration)), 'la rangée renvoyée est allumée, et son geste l\'éteindra');

		$this->executePage('amap/configuration:doUpdateFormEmail', [
			'amap' => $this->amap,
			'emailForm' => '0'
		]);

		$this->assertFalse(ConfigurationLib::readByStructure($eStructure)['emailForm'], 'et cesse de l\'être');

		$this->configureForm(features: []);

		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdateForm'], $this->executePage('amap/configuration:doUpdateFormEmail', [
			'amap' => $this->amap,
			'emailForm' => '1'
		]), 'un collectif qui n\'a pas allumé le formulaire n\'en règle pas l\'avis');

	}

	/** Une AMAP réglée comme la méthode le suppose, et son administrateur connecté. */
	private function configureForm(array $features = ['form'], array $fields = [], ?int $capacity = NULL): \structure\Structure {

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

		$eStructure = $this->getStructure($this->amap);

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;
		$eConfiguration['formFields'] = $fields;
		$eConfiguration['formCapacity'] = $capacity;
		$eConfiguration['emailForm'] = FALSE;
		$eConfiguration['charter'] = '<p>Chaque adhérent assure au moins deux permanences par saison.</p>';

		// Sans `build()` : l'étape `toggle` de `features` et de `formFields` prend une clé et un état, et
		// le décor pose des listes entières. `emailForm` est un booléen que le décor remet à non, et la
		// capacité est celle qu'il choisit, dans les bornes du schéma. La charte est écrite d'office pour
		// que l'interrupteur de la case puisse s'ouvrir comme les autres.
		ConfigurationLib::update($eConfiguration, ['features', 'formFields', 'formCapacity', 'emailForm', 'charter']);

		// ⚠️ `ConfigurationLib::getByStructure()` mémoïse la ligne par id de structure pour tout le
		// processus : sans cette purge, la porte `acceptUpdateForm` lirait les réglages d'avant.
		$this->forgetSeed();

		return $eStructure;

	}

	/**
	 * L'état de l'interrupteur que porte une rangée, et la valeur que son geste poste.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private static function getSwitch(string $html): array {

		preg_match('#<(?:a|button) ([^>]*field-switch[^>]*)>#', $html, $match);
		preg_match('#field-switch-(on|off)#', $match[1] ?? '', $state);
		preg_match('#post-(?:value|email-form)="([^"]*)"#', $match[1] ?? '', $value);

		return [$state[1] ?? NULL, $value[1] ?? NULL];

	}

}
?>
