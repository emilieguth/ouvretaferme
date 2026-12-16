<?php
namespace media;

/**
 * Une image que l'envoi refuse se nomme dans le refus, lot L-nouveau-sujet-toxique : plusieurs photos choisies d'un coup
 * se refusent une à une, et un refus sans nom ne dit pas laquelle reprendre. Le nom vient du fichier envoyé, et passe
 * échappé dans le message, qui s'affiche en HTML. Le refus de format du navigateur dit aussi les formats enregistrés, lot L-refus-photos-suite.
 *
 * Tout se joue dans la transaction de `TransactionTest`, annulée après chaque méthode : aucun média ne s'écrit.
 *
 * Lancement : dev/test package=media file=MediaRefusedName
 */
class MediaRefusedNameTest extends \dev\TransactionTest {

	const ALICE = 'decor.f1.admin@example.org';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return new MediaModel();
	}

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// `checkLogged()` le lit par défaut, et la ligne de commande ne le pose pas.
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testARefusedImageIsNamed(): void {

		$eUser = \user\User::model()
			->select(['id', 'firstName', 'lastName', 'vignette', 'visibility', 'status', 'email'])
			->whereEmail(self::ALICE)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.self::ALICE.', monté par dev/test package=structure file=Fixture') === FALSE) {
			return;
		}

		\user\ConnectionLib::setOnline($eUser);

		$file = tempnam(sys_get_temp_dir(), 'media-refused');
		file_put_contents($file, 'pas une image');
		$_FILES = ['file' => ['name' => 'zz<b>photo.png', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)]];

		try {
			$action = $this->runPage('media/index:put', ['type' => 'forum-photo']);
		} finally {
			$_FILES = [];
			@unlink($file);
		}

		$this->assertTrue($action instanceof \FailAction and $action->getFailWatch()->has('imageInvalid'), 'le fichier se refuse : '.get_class($action));

		$messages = $action instanceof \FailAction ? array_column($action->getFailWatch()->format(), 1) : [];

		$this->assertEquals([s("Ouvretaferme ne peut pas enregistrer le fichier {name} comme image.", ['name' => 'zz&lt;b&gt;photo.png'])], $messages, 'le refus nomme le fichier, échappé');

		// Le navigateur reprend les messages, avec le nom à poser
		$javascript = new AlertUi()->getJavascript();

		$this->assertTrue(str_contains($javascript['imageUnreadable'], '{name}'), 'le message d\'image illisible attend le nom');
		$this->assertTrue(str_contains($javascript['imageTypeOne'], '{name}'), 'le refus de format attend le nom');

		// Le refus de format dit les formats que `MediaLib::putFile()` enregistre, lus dans le réglage, et le SVG qu'il rend en image
		foreach(MediaSetting::IMAGES_INPUT_TYPE as $type) {
			$this->assertTrue(str_contains($javascript['imageTypeOne'], strtoupper(image_type_to_extension($type, FALSE))), 'le refus de format dit '.image_type_to_extension($type, FALSE));
		}

		$this->assertTrue(str_contains($javascript['imageTypeOne'], 'SVG'), 'le refus de format dit SVG');

	}

	/** Une action postée par la vraie page, ce qu'elle lève. Forme reprise de `forum\ProfileNameTest::runPage()`. */
	private function runPage(string $page, array $post): \Throwable {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		$_POST = $post;
		$_REQUEST = $_POST;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $page), new \stdClass());
		} catch(\Throwable $e) {
			return $e;
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		return new \LogicException('l\'action '.$page.' n\'a rien levé');

	}

}
?>
