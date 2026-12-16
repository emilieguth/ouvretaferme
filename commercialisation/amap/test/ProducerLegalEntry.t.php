<?php
namespace amap;

/**
 * Une structure entre dans l'AMAP avec ses informations légales, ou n'y entre pas : sans elles, ses
 * ventes de l'AMAP ne passeraient jamais livrées.
 *
 * Ce qui s'y prouve :
 * 1. `ProducerLib::create()` refuse une structure française à qui manque le nom, la ville ou le
 *    SIRET, et une structure hors de France à qui manque le nom ; rien n'est écrit ;
 * 2. une structure hors de France sans SIRET entre, et une structure qui ne se déclare pas juridique
 *    aussi, `Structure::getLegalMissing()` n'ayant rien à lui demander ;
 * 3. l'invitation refusée ne compte pas l'acceptation et ne crée pas l'adhésion ;
 * 4. un producteur retiré qui revient par une invitation reste retiré ;
 * 5. le bureau ne réactive pas un producteur dont la structure est incomplète, et l'écran sait que
 *    c'est la seule raison ;
 * 6. parmi plusieurs structures, celle qui est incomplète ne se coche pas, et la seule complète est
 *    cochée d'avance.
 *
 * Décor : `AmapFixtureTest`, les deux structures du producteur du décor, complètes par le semis et
 * rendues incomplètes dans la transaction de chaque méthode, sauf la troisième qui valide la sienne.
 *
 * Lancement : dev/test package=amap file=ProducerLegalEntry
 */
class ProducerLegalEntryTest extends AmapFixtureTest {

	public function testCreateRefusesAStructureWithoutItsInformation(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		foreach([
			'rien' => [[], ['legalName', 'legalCity', 'siret']],
			'le SIRET seul' => [['legalName' => 'zzTest Fournil', 'legalCity' => 'Auch'], ['siret']],
			'hors de France, le nom' => [['legalCountry' => \user\UserSetting::COUNTRY_BELGIUM[0], 'legalCity' => 'Mons'], ['legalName']],
		] as $case => [$values, $missing]) {

			$this->unlegalize($this->structureFirst, $values);

			$fw = new \FailWatch();

			$this->createProducer($this->newProducer($this->structureFirst), $this->getUser($this->userProducer));

			$this->assertEquals([['Producer::legal', ['missing' => $missing]]], array_map(fn(array $fail) => [$fail[1], $fail[2]], $fw->get()), $case.' : le refus nomme ce qui manque');
			$this->assertEquals(0, $this->countProducers($this->structureFirst), $case.' : aucune ligne');

		}

	}

	public function testCreateAcceptsWhatTheRuleDoesNotAsk(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->unlegalize($this->structureFirst, ['legalCountry' => \user\UserSetting::COUNTRY_BELGIUM[0], 'legalName' => 'zzTest Fournil', 'legalCity' => 'Mons']);
		$this->unlegalize($this->structureSecond, ['isLegal' => FALSE]);

		foreach([$this->structureFirst => 'hors de France sans SIRET', $this->structureSecond => 'sans existence juridique'] as $structure => $case) {

			$fw = new \FailWatch();

			$this->createProducer($this->newProducer($structure), $this->getUser($this->userProducer));

			$this->assertTrue($fw->ok(), $case.' : '.json_encode($fw->get()));
			$this->assertEquals(1, $this->countProducers($structure), $case.' : la structure livre l\'AMAP');

		}

	}

	/**
	 * Hors de la transaction de `setUp()` : le refus dans `InviteLib::accept()` annule toute la pile, et
	 * c'est ce qu'elle a écrit avant qu'il faut voir défait.
	 */
	public function testRefusedInvitationIsNotConsumed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->leaveTransaction();

		$eInvite = new \structure\Invite();

		try {

			$this->unlegalize($this->structureFirst, []);
			$this->unlegalize($this->structureSecond, []);

			$eStructureAmap = $this->getStructure($this->amap);

			$eInvite = new \structure\Invite([
				'structure' => $eStructureAmap,
				'type' => \structure\Invite::MEMBER,
				'memberRole' => \structure\RoleLib::getOne($eStructureAmap, 'producer'),
				'email' => NULL,
				'notifyEmail' => FALSE
			]);

			\structure\InviteLib::create($eInvite);

			$eInvite = \structure\InviteLib::getById($eInvite['id'], \structure\Invite::getSelection());
			$eUser = $this->getUser($this->userProducer);

			\user\ConnectionLib::setOnline($eUser);

			\structure\InviteLib::prepareShare($eInvite);

			$eInvite['eProducer']->build(ProducerLib::getPropertiesCreate(), ['producer' => $this->structureFirst]);

			$fw = new \FailWatch();

			$this->assertFalse(\structure\InviteLib::accept($eInvite, $eUser, $eInvite['eProducer']['producer']), 'l\'acceptation est refusée');
			$this->assertTrue($fw->has('Producer::legal'), json_encode($fw->get()));
			$this->assertEquals(0, $this->countProducers($this->structureFirst), 'aucune ligne');
			$this->assertEquals(0, \structure\Invite::model()->whereId($eInvite['id'])->getValue('used'), 'l\'invitation reste à accepter');
			$this->assertEquals(0, \structure\Member::model()->whereUser($eUser)->whereStructure($this->amap)->count(), 'aucune adhésion à l\'AMAP');

		} finally {

			if($eInvite->exists()) {
				\structure\Invite::model()
					->whereId($eInvite['id'])
					->delete();
			}

			// Ce qu'une acceptation passée à tort aurait validé, pour que le rouge reste dans cette méthode
			Producer::model()
				->whereAmap($this->amap)
				->whereProducer('IN', [$this->structureFirst, $this->structureSecond])
				->delete();

			\structure\Member::model()
				->whereUser($this->userProducer)
				->whereStructure($this->amap)
				->delete();

			foreach([$this->structureFirst, $this->structureSecond] as $structure) {
				\structure\FeatureLib::updateFeature($this->getStructure($structure), 'hasAmap', FALSE);
				$this->seedLegal($this->getStructure($structure));
			}

		}

	}

	public function testRetiredProducerReturningStaysRetired(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		ProducerLib::archive(ProducerLib::getById($eProducer['id'], Producer::getSelection()));

		$this->unlegalize($this->structureFirst, []);

		$fw = new \FailWatch();

		$this->createProducer($this->newProducer($this->structureFirst), $this->getUser($this->userProducer));

		$this->assertTrue($fw->has('Producer::legal'), json_encode($fw->get()));
		$this->assertEquals(Producer::ARCHIVED, Producer::model()->whereId($eProducer['id'])->getValue('status'), 'la ligne reste retirée');

	}

	public function testRestoreWaitsForTheStructure(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureFirst);

		ProducerLib::archive(ProducerLib::getById($eProducer['id'], Producer::getSelection()));

		$this->unlegalize($this->structureFirst, ['legalName' => 'zzTest Fournil', 'legalCity' => 'Auch']);

		$eProducer = $this->readProducer($eProducer);

		$this->assertEquals(Producer::RESTORE_REFUSED_LEGAL, $eProducer->getRestoreRefusal(), 'la raison est la structure');
		$this->assertFalse($eProducer->acceptRestore(), 'le bureau ne réactive pas');

		$fw = new \FailWatch();

		$this->restoreProducer($eProducer, $this->getUser($this->userProducer));

		$this->assertEquals(['Producer::restoreLegal'], array_map(fn(array $fail) => $fail[1], $fw->get()), 'le refus le dit');
		$this->assertEquals(Producer::ARCHIVED, Producer::model()->whereId($eProducer['id'])->getValue('status'), 'la ligne reste retirée');

		$eProducer['amapFull'] = TRUE;

		\user\ConnectionLib::setOnline($this->getUser(self::USER));
		$this->assertTrue($eProducer->canRestore(), 'le bureau a le droit : ce qui ferme « Réactiver » est l\'état de la ligne');
		$this->assertEquals(Producer::RESTORE_REFUSED_LEGAL, $eProducer->getRestoreRefusal(), 'dans une AMAP pleine aussi, la raison dite est la structure, que le producteur lève lui-même');
		$this->assertFalse($eProducer->assertRestore(), 'le bureau ne réactive pas');
		$this->assertEquals(Producer::RESTORE_REFUSED_LEGAL, ProducerUi::getRestoreClosedRefusal($eProducer), '« Réactiver » reste, fermé');

		$this->unlegalize($this->structureFirst, ['legalName' => 'zzTest Fournil', 'legalCity' => 'Auch', 'siret' => '00000009900015']);

		$eProducer = $this->readProducer($eProducer);
		$eProducer['amapFull'] = TRUE;

		$this->assertEquals(Producer::RESTORE_REFUSED_FULL, $eProducer->getRestoreRefusal(), 'la structure complétée, reste l\'AMAP pleine');
		$this->assertFalse($eProducer->assertRestore(), 'le bureau ne réactive toujours pas');
		$this->assertEquals(Producer::RESTORE_REFUSED_FULL, ProducerUi::getRestoreClosedRefusal($eProducer), '« Réactiver » reste, fermé');
		$this->assertEquals(NULL, ProducerUi::getRestoreClosedSentence($eProducer), 'la ligne ne redit pas le plafond, que le bloc en tête de la liste dit déjà');

		$eProducer['amapFull'] = FALSE;

		$this->assertEquals(NULL, $eProducer->getRestoreRefusal(), 'la structure complétée se réactive');
		$this->assertTrue($eProducer->assertRestore(), '« Réactiver » s\'ouvre');
		$this->assertEquals(NULL, ProducerUi::getRestoreClosedRefusal($eProducer), 'rien ne le ferme');

	}

	public function testOnlyCompleteStructuresAreChosen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->unlegalize($this->structureFirst, []);

		$cStructure = new \Collection([
			$this->structureFirst => $this->getStructure($this->structureFirst),
			$this->structureSecond => $this->getStructure($this->structureSecond)
		]);

		$values = ProducerUi::getStructureValues($cStructure, new \Collection());

		$this->assertEquals(
			[$this->structureFirst => ['disabled' => 'disabled'], $this->structureSecond => []],
			array_map(fn(array $value) => $value['attributes'], $values),
			'la structure incomplète ne se coche pas'
		);

		$this->assertEquals($this->structureSecond, ProducerUi::getStructureSelected($cStructure), 'la seule complète est cochée d\'avance');

		$this->assertEquals(NULL, ProducerUi::getStructureSelected(new \Collection([$this->structureSecond => $this->getStructure($this->structureSecond)])), 'seule, elle n\'a pas de choix à porter');

	}

	private function newProducer(int $structure): Producer {

		return new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => new \structure\Structure(['id' => $structure]),
			'user' => $this->getUser($this->userProducer)
		]);

	}

	private function link(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$fw = new \FailWatch();

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		$this->assertTrue($fw->ok(), 'le décor rattache la structure : '.json_encode($fw->get()));

		return $eProducer;

	}

	private function readProducer(Producer $eProducer): Producer {

		$eProducer = ProducerLib::getById($eProducer['id'], Producer::getSelection());
		$eProducer['amapFull'] = ProducerLib::isFull($eProducer['amap']);

		return $eProducer;

	}

	private function countProducers(int $structure): int {

		return Producer::model()
			->whereAmap($this->amap)
			->whereProducer($structure)
			->count();

	}

	/**
	 * Le nom, la ville et le SIRET retirés, puis `$values` posées : un état que l'écran des données
	 * légales refuse de fabriquer (`build()` exige chacun), d'où l'écriture directe.
	 */
	private function unlegalize(int $structure, array $values): void {

		\structure\Structure::model()->update($this->getStructure($structure), $values + [
			'isLegal' => TRUE,
			'legalName' => NULL,
			'legalCity' => NULL,
			'siret' => NULL,
			'legalCountry' => 75
		]);

	}

}
