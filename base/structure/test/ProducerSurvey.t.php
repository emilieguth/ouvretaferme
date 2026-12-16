<?php
namespace structure;

/**
 * Le questionnaire des producteurs : posé une seule fois au premier passage sur l'accueil (la fenêtre ne s'ouvre
 * qu'alors), les deux questions obligatoires refusées sans réponse, les formations facultatives, et la réponse
 * définitive, qui retire le questionnaire de l'accueil.
 *
 * Décor : l'administrateur de la ferme F1 du décor des tests. Les questionnaires sont écrits dans la transaction de la
 * méthode, annulée ensuite.
 *
 * Lancement : dev/test package=structure file=ProducerSurvey
 */
class ProducerSurveyTest extends \dev\TransactionTest {

	private const EMAIL_USER = 'decor.f1.admin@example.org';

	private const INPUT = [
		'network' => '1',
		'accounting' => ProducerSurvey::ACCOUNTANT,
		'training' => [ProducerSurvey::CROP, ProducerSurvey::SOFTWARE],
		'funding' => [ProducerSurvey::VIVEA],
	];

	private \user\User $eUser;

	public function init(): void {

		$this->eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::EMAIL_USER)
			->get();

	}

	protected function getTransactionModel(): \ModuleModel {
		return ProducerSurvey::model();
	}

	public function setUp(): void {

		parent::setUp();

		// Chaque cas part d'un compte qui n'a jamais vu le questionnaire. Le produit n'en efface aucun : l'effacement
		// passe donc par le modèle, dans la transaction annulée au tearDown()
		ProducerSurvey::model()
			->whereUser($this->eUser)
			->delete();

	}

	private function answer(array $input): ProducerSurvey {

		$eProducerSurvey = ProducerSurveyLib::getByUser($this->eUser);
		$eProducerSurvey->build(ProducerSurveyLib::getPropertiesUpdate(), $input);

		return $eProducerSurvey;

	}

	public function testOpensOnce(): void {

		if($this->assertDecorPresent($this->eUser->notEmpty(), 'le compte '.self::EMAIL_USER) === FALSE) {
			return;
		}

		$this->assertTrue(ProducerSurveyLib::getOrCreateByUser($this->eUser)['isNew'], 'le premier passage ouvre la fenêtre');
		$this->assertFalse(ProducerSurveyLib::getOrCreateByUser($this->eUser)['isNew'], 'le passage suivant ne la rouvre pas');

		$this->assertEquals(1, ProducerSurvey::model()->whereUser($this->eUser)->count(), 'un seul questionnaire par compte');
		$this->assertTrue(ProducerSurveyLib::getByUser($this->eUser)->acceptUpdate(), 'le questionnaire posé attend sa réponse');

	}

	public function testAnswered(): void {

		if($this->assertDecorPresent($this->eUser->notEmpty(), 'le compte '.self::EMAIL_USER) === FALSE) {
			return;
		}

		ProducerSurveyLib::getOrCreateByUser($this->eUser);

		$fw = new \FailWatch();

		$eProducerSurvey = $this->answer(self::INPUT);

		$this->assertTrue($fw->ok(), 'une réponse complète est acceptée : '.$fw);

		ProducerSurveyLib::update($eProducerSurvey, ProducerSurveyLib::getPropertiesUpdate());

		$eProducerSurveyRead = ProducerSurveyLib::getByUser($this->eUser);

		$this->assertTrue($eProducerSurveyRead['network'], 'l\'adhésion au réseau est enregistrée');
		$this->assertEquals(ProducerSurvey::ACCOUNTANT, $eProducerSurveyRead['accounting'], 'la tenue de la comptabilité est enregistrée');
		$this->assertTrue($eProducerSurveyRead['training']->value(ProducerSurvey::SOFTWARE), 'les thématiques cochées sont enregistrées');
		$this->assertFalse($eProducerSurveyRead['training']->value(ProducerSurvey::ANIMAL), 'une thématique non cochée ne l\'est pas');
		$this->assertTrue($eProducerSurveyRead['funding']->value(ProducerSurvey::VIVEA), 'le financement est enregistré');
		$this->assertTrue($eProducerSurveyRead['answeredAt'] !== NULL, 'la réponse est datée');
		$this->assertFalse($eProducerSurveyRead->acceptUpdate(), 'une réponse envoyée ne se reprend pas, et l\'accueil cesse de proposer le questionnaire');

	}

	public function testRequired(): void {

		if($this->assertDecorPresent($this->eUser->notEmpty(), 'le compte '.self::EMAIL_USER) === FALSE) {
			return;
		}

		ProducerSurveyLib::getOrCreateByUser($this->eUser);

		$fw = new \FailWatch();

		$this->answer([]);

		$this->assertTrue($fw->has('ProducerSurvey::network.required'), 'l\'adhésion au réseau est exigée : '.$fw);
		$this->assertTrue($fw->has('ProducerSurvey::accounting.required'), 'la tenue de la comptabilité est exigée : '.$fw);

		$fw = new \FailWatch();

		$this->answer(['network' => '0', 'accounting' => ProducerSurvey::SELF]);

		$this->assertTrue($fw->ok(), 'les formations sont facultatives : '.$fw);

	}

}
?>
