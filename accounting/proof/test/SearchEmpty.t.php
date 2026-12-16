<?php
namespace proof;

/**
 * La recherche des justificatifs n'est offerte que sur une structure qui en porte, tous onglets
 * confondus, corbeille comprise (chantier ds-compta, lot 13). Sans aucun justificatif, l'omnibox de
 * l'en-tête disparaît ; une recherche posée qui ne trouve rien la garde.
 *
 * La route est exécutée pour de vrai (\Page::execute), sur F1, qui ne porte aucun justificatif. Le
 * modèle de `executePage()` est `accounting/account/test/AncillaryRoute.t.php`.
 *
 * Lancement : dev/test package=proof file=SearchEmpty
 */
class SearchEmptyTest extends ProofFixtureTest {

	public function testStructureWithoutProofHasNoSearch(): void {

		$this->assertEquals(0, Proof::model()->count(), 'le décor ne porte aucun justificatif');

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage([], $dataView), 'les justificatifs s\'affichent');
		$this->assertTrue($dataView->isProofEmpty, 'aucun justificatif : pas de recherche');

	}

	public function testSearchWithoutResultKeepsTheSearch(): void {

		$this->depositOk();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage([], $dataView), 'les justificatifs s\'affichent');
		$this->assertFalse($dataView->isProofEmpty, 'un justificatif : la recherche est offerte');

		$this->assertEquals(\ViewAction::class, $this->executePage(['search' => 'Aucun justificatif ne porte ce nom'], $dataView), 'les justificatifs s\'affichent');
		$this->assertEquals(0, $dataView->found, 'la recherche ne trouve rien');
		$this->assertFalse($dataView->isProofEmpty, 'une recherche sans résultat garde sa recherche');

	}

	/**
	 * Le dépôt de la fiche dépose dans « Nouveaux » : il s'efface devant la zone de dépôt de « Nouveaux » vide et
	 * dans un dossier ouvert, qui dépose dans le sien, et reste sur les autres écrans, corbeille comprise.
	 */
	public function testRecordDepositFollowsTheScreen(): void {

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage([], $dataView), 'les justificatifs s\'affichent');
		$this->assertTrue($dataView->isDepositInline, 'contrôle du décor : « Nouveaux » vide porte la zone de dépôt');
		$this->assertFalse($dataView->record['deposit'], 'devant la zone de dépôt, la fiche ne dépose pas');

		$this->depositOk();

		$this->assertEquals(\ViewAction::class, $this->executePage([], $dataView), 'les justificatifs s\'affichent');
		$this->assertTrue($dataView->record['deposit'], 'un justificatif dans « Nouveaux » : la fiche dépose');

		$this->assertEquals(\ViewAction::class, $this->executePage(['tab' => 'trash'], $dataView), 'la corbeille s\'affiche');
		$this->assertTrue($dataView->record['deposit'], 'la corbeille garde le dépôt de la fiche');

		$this->assertEquals(\ViewAction::class, $this->executePage(['tab' => Proof::INSURANCE], $dataView), 'le dossier s\'affiche');
		$this->assertFalse($dataView->record['deposit'], 'un dossier ouvert dépose dans le sien');

	}

	/**
	 * R-08c, S1 : la nature voyage dans l'adresse, et une valeur hors de l'enum ne filtre rien.
	 */
	public function testTheNatureIsReadFromTheAddress(): void {

		$this->depositOk();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage(['nature' => Proof::CREDIT_NOTE], $dataView), 'les justificatifs s\'affichent');
		$this->assertEquals(Proof::CREDIT_NOTE, $dataView->search->get('nature'), 'la nature de l\'adresse filtre la page');
		$this->assertEquals(0, $dataView->found, 'le justificatif sans nature n\'est pas un avoir');
		$this->assertFalse($dataView->isProofEmpty, 'une nature sans résultat garde sa recherche');

		$this->assertEquals(\ViewAction::class, $this->executePage(['nature' => 'devis'], $dataView), 'les justificatifs s\'affichent');
		$this->assertTrue($dataView->search->empty(), 'une nature inconnue ne filtre rien');
		$this->assertEquals(1, $dataView->found, 'et la page montre tout');

	}

	/** « 0 » est vide pour `\Search` : la page ne le compte pas comme une recherche, ni à l'écran ni dans ses requêtes. */
	public function testZeroIsNoSearch(): void {

		$this->depositOk();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage(['search' => '0'], $dataView), 'les justificatifs s\'affichent');
		$this->assertEquals('', $dataView->search->get('text'), 'le texte s\'efface');
		$this->assertTrue($dataView->search->empty(), 'la recherche est vide');
		$this->assertEquals(1, $dataView->found, 'et les compteurs ne filtrent rien');

	}

	public function testHeaderFollowsItsParameter(): void {

		$search = new ProofOmniboxUi()->get(\structure\Structure::getConnected(), 'todo', ProofLib::getSearch(''), 0);

		$h = new ProofUi()->getHeader($search);

		$this->assertTrue(str_contains($h, $search), 'avec la recherche, l\'omnibox est dans l\'en-tête');

	}

	/**
	 * Exécute la route comme le ferait le navigateur, sous l'administrateur du décor, et rend la classe de
	 * ce qu'elle lève ; sur une `ViewAction`, ce que la page passe à la vue est rendu dans `$dataView`.
	 */
	private function executePage(array $input, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		$this->connectAuthor();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), et la page lit GET()
		$request = $input + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, '@/justificatifs'), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
