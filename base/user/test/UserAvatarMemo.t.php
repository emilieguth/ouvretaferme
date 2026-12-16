<?php
namespace user;

/**
 * L'avatar se lit une fois par utilisateur et par processus (`UserAvatarLib::getByUser()`) : une 404 ou une 403 rejoue le
 * gabarit commun (`PageLib::common()`), qui ne le relit plus. Chaque écriture du Lib le fait relire.
 *
 * Pas de `TransactionTest` : la mémoïsation ne joue qu'hors transaction. Les cas écrivent donc pour de bon, par le Lib,
 * sur un compte du décor sans avatar, et le Lib retire dans un `finally` l'avatar qu'ils ont posé.
 *
 * Qu'une lecture faite dans une transaction ne se garde pas, son annulation la rendant fausse, demande une transaction que
 * ce test n'ouvre pas : l'éprouvent les méthodes de `UserAvatarTest`, chacune dans la sienne, qui lisent un compte dont
 * une méthode précédente a écrit l'avatar puis annulé l'écriture (`testAccountCanReleasePhoto()`,
 * `testAccountAvatarEntry()`).
 *
 * Lancement : dev/test package=user file=UserAvatarMemo
 */
class UserAvatarMemoTest extends \Test {

	// Un compte du décor sans structure, à qui aucun écran ne fait faire d'avatar
	const USER = 'decor.sans.structure@example.org';

	private User $eUser;

	public function init() {

		$this->eUser = User::model()
			->select(['id', 'vignette'])
			->whereEmail(self::USER)
			->get();

	}

	public function testReadOncePerUser(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		$this->assertEquals(1, $this->countQueries(fn() => UserAvatarLib::getByUser($this->eUser)), 'première lecture');
		$this->assertEquals(0, $this->countQueries(fn() => UserAvatarLib::getByUser($this->eUser)), 'seconde lecture, sur le gabarit rejoué par une erreur');

	}

	public function testWriteForgets(): void {

		if($this->assertDecor() === FALSE) {
			return;
		}

		// L'absence d'avatar se garde aussi : c'est elle que la création doit oublier
		UserAvatarLib::getByUser($this->eUser);

		try {

			// L'avatar le plus simple que le Lib accepte : build() vérifierait une composition postée, et le cas n'éprouve que
			// l'oubli qui suit l'écriture
			UserAvatarLib::create(new UserAvatar([
				'user' => $this->eUser,
				'composition' => UserAvatarLib::getDefault(),
				'replacesPhoto' => FALSE
			]));

			$this->assertEquals(1, $this->countQueries(fn() => UserAvatarLib::getByUser($this->eUser)), 'la création fait relire');

			$this->assertTrue(UserAvatarLib::getByUser($this->eUser)->notEmpty(), 'la lecture qui suit la création rend l\'avatar créé');

			$eUserAvatar = $this->getWritten();

			// Une composition vide, celle d'un avatar qui importe un modèle (`createForUpload()`) : build() vérifierait une
			// composition postée, et le cas n'éprouve que l'oubli
			$eUserAvatar['composition'] = NULL;
			UserAvatarLib::update($eUserAvatar, ['composition']);

			$this->assertEquals(1, $this->countQueries(fn() => UserAvatarLib::getByUser($this->eUser)), 'la mise à jour fait relire');
			$this->assertEquals(NULL, UserAvatarLib::getByUser($this->eUser)['composition'], 'la lecture qui suit la mise à jour rend la composition écrite');

			// La composition par défaut revient, sans build() pour la même raison
			$eUserAvatar['composition'] = UserAvatarLib::getDefault();
			UserAvatarLib::updateCollection(new \Collection([$eUserAvatar['id'] => $eUserAvatar]), $eUserAvatar, ['composition']);

			$this->assertEquals(1, $this->countQueries(fn() => UserAvatarLib::getByUser($this->eUser)), 'la mise à jour d\'une collection fait relire');
			$this->assertDiffer(NULL, UserAvatarLib::getByUser($this->eUser)['composition'], 'la lecture qui suit la mise à jour d\'une collection rend la composition écrite');

			UserAvatarLib::delete($this->getWritten());

			$this->assertEquals(1, $this->countQueries(fn() => UserAvatarLib::getByUser($this->eUser)), 'la suppression fait relire');
			$this->assertTrue(UserAvatarLib::getByUser($this->eUser)->empty(), 'la lecture qui suit la suppression ne rend plus d\'avatar');

		} finally {

			$eUserAvatarLeft = $this->getWritten();

			if($eUserAvatarLeft->notEmpty()) {
				UserAvatarLib::delete($eUserAvatarLeft);
			}

		}

	}

	/**
	 * L'avatar du compte avec ce que les écritures du Lib attendent, lu sans passer par ce qui est gardé : un élément gardé
	 * se modifierait avec l'écriture, et la lecture suivante rendrait la valeur écrite sans relire.
	 */
	private function getWritten(): UserAvatar {

		return UserAvatar::model()
			->select([
				'id', 'replacesPhoto', 'photo',
				'user' => ['vignette']
			])
			->whereUser($this->eUser)
			->get();

	}

	private function assertDecor(): bool {

		if($this->assertDecorPresent($this->eUser->notEmpty(), 'le compte '.self::USER) === FALSE) {
			return FALSE;
		}

		return $this->assertDecorPresent(UserAvatar::model()->whereUser($this->eUser)->exists() === FALSE, 'le compte '.self::USER.' sans avatar');

	}

}
?>
