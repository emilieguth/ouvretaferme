<?php
namespace quotation;

/**
 * /releves-de-prix : l'invitation à donner ses prix dépend de qui lit la page. Le tunnel de contribution renvoie à
 * l'accueil qui a déjà un compte, et les relevés d'une ferme ne s'ouvrent qu'à qui la gère, sur un atelier végétal.
 *
 * Lancement : dev/test package=quotation file=Public
 */
class PublicTest extends \Test {

	public function testAnonymousHasNoFarmToContributeFrom(): void {

		$data = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->read($data));
		$this->assertTrue($data->eStructureContribute->empty());

		$this->assertTrue(new PublicUi()->getCta() !== '');

	}

	public function testTheFirstFarmThatOpensIsChosen(): void {

		$eStructure = ContributeLib::getOpenStructure($this->getStructures([
			12 => [FALSE, TRUE],
			13 => [TRUE, FALSE],
			14 => [TRUE, TRUE],
			15 => [TRUE, TRUE],
		]));

		$this->assertEquals(14, $eStructure['id']);
		$this->assertTrue(new PublicUi(TRUE, $eStructure)->getCta() !== '');

	}

	/**
	 * Aucun lien n'y mènerait qu'à un refus ou à l'accueil : la page ne l'invite pas.
	 */
	public function testAnAccountWithoutAnOpenFarmIsNotInvited(): void {

		$eStructure = ContributeLib::getOpenStructure($this->getStructures([
			12 => [FALSE, TRUE],
			13 => [TRUE, FALSE],
		]));

		$this->assertTrue($eStructure->empty());
		$this->assertEquals('', new PublicUi(TRUE, $eStructure)->getCta());

		$this->assertTrue(ContributeLib::getOpenStructure(new \Collection())->empty());

	}

	/**
	 * Les réponses des deux questions sont posées d'avance : le choix seul est éprouvé ici, leurs règles ont leurs tests.
	 */
	private function getStructures(array $answers): \Collection {

		$cStructure = new \Collection();

		foreach($answers as $id => [$canManage, $acceptQuotation]) {

			$eStructure = new class(['id' => $id, 'type' => \structure\Structure::PRODUCER]) extends \structure\Structure {

				public bool $answerManage = FALSE;
				public bool $answerQuotation = FALSE;

				public function canManage(): bool {
					return $this->answerManage;
				}

				public function acceptQuotation(): bool {
					return $this->answerQuotation;
				}

			};

			$eStructure->answerManage = $canManage;
			$eStructure->answerQuotation = $acceptQuotation;

			$cStructure[$id] = $eStructure;

		}

		$ccStructure = new \Collection([\structure\Structure::PRODUCER => $cStructure]);
		$ccStructure->setDepth(2);

		return $ccStructure;

	}

	private function read(\stdClass $data): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$data->ccStructureUser ??= new \Collection();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		try {
			\Page::execute(\Route::getCompatiblePages('releves-de-prix'), $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
