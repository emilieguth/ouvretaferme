<?php
namespace dev;

/**
 * La lecture d'un fichier reçu (\Upload, framework/core/Upload.php) : la forme que poste le navigateur, le
 * chemin admis seulement d'un envoi, et l'envoi qu'un test simule
 */
class UploadTest extends \Test {

	public function testNothingPosted(): void {

		$this->assertFalse(\Upload::get('csv')->exists(), 'aucun champ');
		$this->assertFalse(\Upload::get('csv')->ok());
		$this->assertEquals([], \Upload::getList('csv'));

		$_FILES['csv'] = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];
		$this->assertFalse(\Upload::get('csv')->exists(), 'un champ laissé vide');
		$this->assertEquals([], \Upload::getList('csv'));

	}

	public function testSimulatedFile(): void {

		\Upload::simulate('csv', "a;b\n", '../../import.csv');

		$upload = \Upload::get('csv');
		$this->assertTrue($upload->ok());
		$this->assertEquals('import.csv', $upload->name, 'le nom perd son chemin');
		$this->assertEquals(4, $upload->size);
		$this->assertEquals("a;b\n", $upload->getContent());

		$this->assertEquals([0], array_keys(\Upload::getList('csv')), 'un champ seul se lit comme une liste d\'un fichier');

		$path = $upload->getPath();
		\Upload::reset();
		$this->assertFalse(is_file($path), 'reset() efface le fichier simulé');
		$this->assertFalse(\Upload::get('csv')->exists(), 'et vide $_FILES');

	}

	public function testListPostedOnASingleField(): void {

		// Un champ seul posté sous `csv[]` : PHP range des tableaux là où la page lit un chemin
		\Upload::simulate('csv', 'x', 'a.csv', 0);

		$upload = \Upload::get('csv');
		$this->assertFalse($upload->exists(), 'une liste n\'est pas un fichier seul');
		$this->assertFalse($upload->ok());

	}

	public function testList(): void {

		\Upload::simulate('fec', 'un', 'a.txt', 0);
		\Upload::simulate('fec', 'deux', 'b.txt', 2);
		$_FILES['fec']['name'][3] = '';
		$_FILES['fec']['type'][3] = '';
		$_FILES['fec']['tmp_name'][3] = '';
		$_FILES['fec']['error'][3] = UPLOAD_ERR_NO_FILE;
		$_FILES['fec']['size'][3] = 0;

		$list = \Upload::getList('fec');
		$this->assertEquals([0, 2], array_keys($list), 'les clés du formulaire, sans le fichier non choisi');
		$this->assertEquals('deux', $list[2]->getContent());

		// Un niveau de plus (`fec[2][]`) n'est pas une liste de fichiers
		$_FILES['nested'] = ['name' => [['a']], 'type' => [['']], 'tmp_name' => [['/tmp/a']], 'error' => [[0]], 'size' => [[1]]];
		$this->assertEquals([], \Upload::getList('nested'));

		// Sauf à y descendre par sa clé
		\Upload::simulate('statements', 'trois', 'c.pdf');
		$_FILES['statements'] = array_map(fn($value) => [2 => [$value]], $_FILES['statements']);
		$this->assertEquals([0], array_keys(\Upload::getList('statements', 2)));
		$this->assertEquals('trois', \Upload::getList('statements', 2)[0]->getContent());
		$this->assertEquals([], \Upload::getList('statements', 5), 'une ligne sans fichier');

	}

	public function testPathOnlyFromAnUpload(): void {

		// Posté à la main, `tmp_name` désignerait un fichier du serveur
		$_FILES['csv'] = ['name' => 'hosts', 'type' => '', 'tmp_name' => '/etc/hosts', 'error' => UPLOAD_ERR_OK, 'size' => 10];

		$upload = \Upload::get('csv');
		$this->assertTrue($upload->exists());
		$this->assertFalse($upload->ok());

		try {
			$upload->getContent();
			$this->assertTrue(FALSE, 'getContent() lève sur un fichier qui n\'est pas arrivé par un envoi');
		} catch(\Exception $e) {
			$this->assertEquals('Upload is not ok', $e->getMessage());
		}

	}

	public function testTooBig(): void {

		$_FILES['csv'] = ['name' => 'gros.csv', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0];

		$upload = \Upload::get('csv');
		$this->assertTrue($upload->exists(), 'un fichier choisi, arrivé incomplet');
		$this->assertTrue($upload->isTooBig());
		$this->assertFalse($upload->ok());
		$this->assertEquals([0], array_keys(\Upload::getList('csv')), 'la liste le garde, pour que la page dise pourquoi');

		$_FILES['csv']['error'] = UPLOAD_ERR_PARTIAL;
		$this->assertFalse(\Upload::get('csv')->isTooBig());

	}

}
?>
