<?php
namespace proof;

/**
 * Une page ajoutée ou retirée depuis la fiche d'un justificatif photo : la réponse se rend, la page
 * passée en base. La fiche est une page entière depuis le 2026-10-07, et non plus un panneau posé sur la
 * liste : la réponse n'a aucune ligne de la liste à redessiner. Le 2026-11-18, la réponse redessinait
 * encore cette ligne, avec un justificatif que `ProofLib::fillList()` n'avait pas complété, et levait
 * sur ce qu'il pose, `eLoan` compris, après avoir écrit la page.
 *
 * Lancement : dev/test package=proof file=FileRead
 */
class FileReadTest extends ProofFixtureTest {

	public function testDeleteFromSheetRenders(): void {

		$eProof = $this->depositOk(self::getJpeg(), 'ticket.jpg');
		$eFileSecond = $this->addFile($eProof);

		$this->connectAuthor();

		$action = $this->runPage('doDeleteFile', 'POST', ['id' => (string)$eFileSecond['id'], 'origin' => 'read'], 'proof/proof');

		$this->assertTrue($action instanceof \ViewAction, 'la page se retire depuis la fiche');
		$this->assertEquals(1, Proof::model()->select('files')->whereId($eProof)->get()['files'], 'le justificatif garde une page');
		$this->assertEquals('', $this->render(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action), 'doDeleteFile'), 'et la réponse de la fiche se rend');

	}

	/**
	 * La réponse de `doCreateFile` à la fiche, sur les données que la route lui pose. La route elle-même ne
	 * se joue pas en ligne de commande : `FileLib::getUploaded()` passe par `is_uploaded_file()`, qui
	 * refuse tout fichier qu'aucun envoi HTTP n'a déposé.
	 */
	public function testCreateFromSheetRenders(): void {

		$eProof = $this->depositOk(self::getJpeg(), 'ticket.jpg');
		$eFileSecond = $this->addFile($eProof);

		$this->connectAuthor();

		$eProofRead = ProofLib::getById($eProof['id'], Proof::getSelection());

		ProofLib::fillLinks(new \Collection([$eProofRead]));
		ProofLib::fillVatRequired(new \Collection([$eProofRead]));
		ProofLib::fillDocumented(new \Collection([$eProofRead]));
		SuggestionLib::fillProofs(new \Collection([$eProofRead]));
		ProofLib::fillFolders(new \Collection([$eProofRead]), FolderLib::getAll());
		ProofLib::fillFiles(new \Collection([$eProofRead]));

		$data = new \stdClass();
		$data->origin = 'read';
		$data->row = NULL;
		$data->page = 1;
		$data->converted = FALSE;
		$data->e = $eProofRead['cFile'][$eFileSecond['id']];

		$this->assertEquals('', $this->render($data, 'doCreateFile'), 'la réponse de la fiche se rend après l\'ajout');

	}

	/**
	 * La vue `$name` de `proof.v.php` rendue sur `$data` comme pour le navigateur : rien en cas de succès,
	 * sinon ce qui l'a interrompue. Une vue s'enregistre sous son nom dans un registre unique du processus
	 * (`View::__construct()`), où deux fichiers de vue qui déclarent `index` se refusent : le fichier se
	 * charge sur un registre vide, que le test rend ensuite tel qu'il l'a trouvé.
	 */
	private function render(\stdClass $data, string $name): string {

		$views = new \ReflectionProperty(\View::class, 'views');
		$viewsBefore = $views->getValue();
		$views->setValue(NULL, []);

		ob_start();

		try {
			require \Package::getFileFromUri('proof/proof', 'view');
			new \ViewAction($data, view: $views->getValue()[$name])->run();
			return '';
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			ob_end_clean();
			$views->setValue(NULL, $viewsBefore);
		}

	}

	/** Une page de plus, comme `doCreateFile` l'écrit, `build()` compris. */
	private function addFile(Proof $eProof): File {

		$eFile = new File([
			'proof' => ProofLib::getById($eProof['id'], Proof::getSelection()),
		]);

		ProofLib::fillLinks(new \Collection([$eFile['proof']]));

		$fw = new \FailWatch();

		$eFile->build(['content'], ['content' => self::getJpeg()], new \PropertyList('create', 'page'));

		if($fw->ko()) {
			throw new \Exception('page refusée : '.json_encode($fw->get()));
		}

		FileLib::create($eFile);

		return $eFile;

	}

	/** Un JPEG différent à chaque appel, une page déjà déposée étant refusée comme doublon. */
	private static function getJpeg(): string {

		$image = new \Imagick();
		$image->newPseudoImage(120, 80, 'gradient:#4a7c2f-#f2e8cf');
		$image->setImageFormat('jpeg');
		$image->setImageProperty('comment', bin2hex(random_bytes(8)));

		$content = $image->getImageBlob();
		$image->clear();

		return $content;

	}

}
?>
