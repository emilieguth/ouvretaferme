<?php
namespace gallery;

/**
 * Une photo se crée depuis le hash d'un fichier déjà déposé : `PhotoLib::canCreate()` ne l'accepte que
 * pour le compte qui a déposé ce fichier, dans la galerie.
 *
 * Décor : deux membres de F1. Les lignes de média sont posées dans la transaction.
 *
 * Lancement : dev/test package=gallery file=PhotoHash
 */
class PhotoHashTest extends \dev\TransactionTest {

	const AUTHOR = 'decor.f1.planning@example.org';
	const OTHER = 'decor.f1.admin@example.org';

	const HASH_GALLERY = 'zztestgalleryhash001';
	const HASH_EDITOR = 'zztesteditorhash0001';

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return \media\Media::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testAHashIsAcceptedForItsUploaderOnly(): void {

		$eUserAuthor = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::AUTHOR)->get();
		$eUserOther = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::OTHER)->get();

		if($this->assertDecorPresent($eUserAuthor->notEmpty() and $eUserOther->notEmpty(), 'deux membres de F1 du décor') === FALSE) {
			return;
		}

		foreach(['gallery' => self::HASH_GALLERY, 'editor' => self::HASH_EDITOR] as $type => $hash) {
			$eMedia = new \media\Media(['user' => $eUserAuthor, 'type' => $type, 'hash' => $hash]);
			\media\Media::model()->insert($eMedia);
		}

		\user\ConnectionLib::setOnline($eUserAuthor);

		$this->assertTrue(PhotoLib::canCreate(self::HASH_GALLERY) === TRUE, 'le compte qui a déposé le fichier en fait une photo');
		$this->assertTrue(PhotoLib::canCreate(self::HASH_EDITOR) === FALSE, 'un fichier déposé ailleurs que dans la galerie est refusé');
		$this->assertTrue(PhotoLib::canCreate('zztestinconnu0000001') === FALSE, 'un hash inconnu est refusé');

		\user\ConnectionLib::setOnline($eUserOther);

		$this->assertTrue(PhotoLib::canCreate(self::HASH_GALLERY) === FALSE, 'le hash déposé par un autre compte est refusé');

	}

}
?>
