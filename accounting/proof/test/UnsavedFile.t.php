<?php
namespace proof;

/**
 * Un fichier envoyé par une transaction qui échoue ne reste pas sur le disque. `FileLib::send()` l'écrit
 * avant la ligne `proofFile` qui le cite, et l'annulation retire les lignes sans toucher au disque :
 * chacun des trois chemins de dépôt le retire donc après son annulation, par
 * `ProofFileLib::deleteUnsaved()`. Aucune purge ne le rattraperait, `CleanLib` ne voyant que les lignes
 * `media`.
 *
 * Chaque cas force une exception après l'envoi, puis cherche sur le disque les fichiers qu'il a écrits.
 * L'exception annule la transaction entière, celle du test comprise (`rollBack()`,
 * `framework/core/Module.php`) : rien ne se relit après elle, et la transaction se rouvre pour que
 * `tearDown()` annule encore la suite.
 *
 * Lancement : dev/test package=proof file=UnsavedFile
 */
class UnsavedFileTest extends ProofFixtureTest {

	public function testAFailedDepositLeavesNoFile(): void {

		$eFile = new class extends File {

			public function offsetSet(mixed $key, mixed $value): void {

				// L'insertion de la ligne pose son id : lever ici, c'est échouer après l'envoi du fichier.
				if($key === 'id') {
					throw new \Exception('insertion refusée');
				}

				File::offsetSet($key, $value);

			}

		};

		$eFile->build(['content'], ['content' => self::getPdf()]);

		$eProof = new Proof();
		$eProof->build(['fileName'], ['fileName' => 'ticket.pdf']);

		$this->assertNoFileLeft(fn() => ProofLib::create($eProof, $eFile), 'un dépôt qui échoue après l\'envoi');

	}

	public function testAFailedPageLeavesNoFile(): void {

		$eProof = $this->depositOk(self::getImage('jpeg'), 'facture.jpg');

		// Le compteur ramené à zéro fait viser à la page suivante la position 1, déjà prise : l'insertion
		// bute sur l'unicité de `proof` et `position`, après l'envoi du fichier. `ProofLib::update()`
		// n'écrit pas `files`, que seul l'ajout ou le retrait d'une page fait bouger.
		Proof::model()->update($eProof, ['files' => 0]);

		$eFile = new File([
			'proof' => ProofLib::getById($eProof['id'], Proof::getSelection()),
		]);

		$eFile->build(['content'], ['content' => self::getImage('jpeg')], new \PropertyList('create', 'page'));

		$this->assertNoFileLeft(fn() => FileLib::create($eFile), 'une page ajoutée qui échoue après l\'envoi');

	}

	public function testAFailedGiveBackLeavesNoFile(): void {

		$content = self::getImage('jpeg');

		$eProof = $this->depositOk($content, 'facture.jpg');

		ProofLib::erase($this->reload($eProof));
		\media\ProofFileLib::deleteFilesPending();

		$eFileErased = FileLib::getByContent($content);

		$this->assertEquals(NULL, $eFileErased['hash'], 'la page est effacée');

		$eFileGiven = new class($eFileErased->getArrayCopy()) extends File {

			public function offsetSet(mixed $key, mixed $value): void {

				// La page reçoit le hash du fichier juste après son envoi.
				if($key === 'hash') {
					throw new \Exception('rendu refusé');
				}

				File::offsetSet($key, $value);

			}

		};

		$eFileNew = new File(['content' => $content]);
		FileLib::prepare($eFileNew);

		$this->assertNoFileLeft(fn() => FileLib::giveBack($eFileGiven, $eFileNew), 'un fichier rendu qui échoue après l\'envoi');

	}

	public function testASavedFileIsKept(): void {

		$eProof = $this->depositOk();

		$eFile = $this->getFile($eProof);

		new \media\ProofFileLib()->deleteUnsaved($eFile['hash']);

		$this->assertEquals([TRUE], $this->getOnDisk(new \Collection([$eFile])), 'un fichier qu\'une ligne `media` cite reste sur le disque');

	}

	private function assertNoFileLeft(\Closure $write, string $message): void {

		$files = StoredFileTest::getLeft();

		$failed = FALSE;

		try {
			$write();
		} catch(\Exception) {
			$failed = TRUE;
		}

		$this->assertTrue($failed, $message.' lève');
		$this->assertEquals([], array_values(array_diff(StoredFileTest::getLeft(), $files)), $message.' ne laisse aucun fichier sur le disque');
		$this->assertFalse(File::model()->inTransaction(), $message.' ne laisse pas de transaction ouverte');

		File::model()->beginTransaction();

	}

}
?>
