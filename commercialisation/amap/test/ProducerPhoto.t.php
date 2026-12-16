<?php
namespace amap;

/**
 * Le dépôt de la photo d'un producteur, par l'action commune des médias (`media/index:put`).
 *
 * Ce qui s'y prouve : la photo est à l'AMAP comme la présentation qu'elle accompagne, donc seul le
 * bureau la dépose. La structure qui livre est refusée, alors qu'elle lit la fiche, et un membre
 * étranger à l'AMAP l'est aussi. Un producteur retiré n'en reçoit plus.
 *
 * Le témoin du bureau ne poste aucun fichier : l'action passe la porte et refuse ensuite l'image
 * absente (`media\imageInvalid`). C'est ce refus-là qui prouve que la porte s'est ouverte, sans écrire
 * de fichier dans le stockage.
 *
 * Isolation : la transaction par méthode de `DistributionFixtureTest`, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=ProducerPhoto
 */
class ProducerPhotoTest extends DistributionFixtureTest {

	public function testOnlyTheOfficeDeposits(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));
		$this->assertEquals([\FailAction::class, 'media\imageInvalid'], $this->put($eProducer), 'témoin : le bureau passe la porte, seule l\'image absente l\'arrête');

		\user\ConnectionLib::setOnline($this->getUser($this->userProducer));
		$this->assertEquals([\NotAllowedAction::class, 'canWrite'], $this->put($eProducer), 'la structure qui livre lit sa fiche et n\'y dépose pas de photo');

		\user\ConnectionLib::setOnline($this->getUser($this->userEmployee));
		$this->assertEquals([\NotAllowedAction::class, 'canWrite'], $this->put($eProducer), 'un utilisateur étranger à l\'AMAP n\'y dépose rien');

	}

	public function testArchivedProducerReceivesNoPhoto(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eProducer = $this->link();

		ProducerLib::archive($eProducer);

		\user\ConnectionLib::setOnline($this->getUser(self::USER));
		$this->assertEquals([\NotExpectedAction::class, 'acceptUpdate'], $this->put($eProducer), 'un producteur retiré ne reçoit plus de photo');

	}

	private function put(Producer $eProducer): array {

		[$class, $reason] = $this->executePage('media/index:put', [
			'type' => 'amap-producer-photo',
			'id' => $eProducer['id']
		]);

		// Le Lib des médias lève ses refus sans passer par `ModulePage`, donc hors de la forme « can not
		// validate » que lit `executePage()` : le nom de la garde suit le message de l'action.
		if($reason !== NULL and preg_match('/Data [a-z ]+: ([a-zA-Z]+)/', $reason, $match)) {
			$reason = $match[1];
		}

		return [$class, $reason];

	}

	private function link(): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($this->structureFirst),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return $eProducer;

	}

}
?>
