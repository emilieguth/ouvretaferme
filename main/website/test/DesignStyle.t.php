<?php
namespace website;

/**
 * L'aperçu d'un site lit dans l'adresse les réglages en cours et les écrit dans un `<style>`
 * (`DesignUi::getStyles()`). Un lien piégé envoyé à l'administrateur du site ne doit pas pouvoir
 * fermer ce `<style>` : chaque réglage refusé par son type retombe sur la valeur en base. Le texte
 * rendu est ici le contrat, celui de l'échappement.
 *
 * Aucune écriture : le site est un élément posé à la main sur F1, dont l'administrateur du décor
 * est le seul compte connecté pendant chaque cas.
 *
 * Lancement : dev/test package=website file=DesignStyle
 */
class DesignStyleTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const OWNER = 'decor.f1.admin@example.org';
	const OBSERVER = 'decor.f1.observateur@example.org';

	const PAYLOAD = 'red;}</style><script>x</script>';

	const PROPERTIES = ['customColor', 'customBackground', 'customLinkColor', 'customFont', 'customTitleFont'];

	private array $getBefore;

	public function setUp(): void {
		$this->getBefore = $_GET;
	}

	public function tearDown(): void {
		$_GET = $this->getBefore;
		\user\ConnectionLib::setOnline(new \user\User());
	}

	private function connect(string $email): bool {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

		if($this->assertDecorPresent($eUser->notEmpty(), 'le compte '.$email.' de FixtureLib::USERS') === FALSE) {
			return FALSE;
		}

		\user\ConnectionLib::setOnline($eUser);
		return TRUE;

	}

	private function render(array $get): string {

		$_GET = $get;

		$eWebsite = new Website([
			'structure' => \structure\StructureLib::getById(self::STRUCTURE),
			'customWidth' => 1000,
			'customText' => Website::BLACK,
			'customColor' => '#112233',
			'customLinkColor' => '#445566',
			'customBackground' => '#fafafa',
			'customFont' => "'Lato', sans-serif",
			'customTitleFont' => "'Lato', sans-serif"
		]);

		return DesignUi::getStyles($eWebsite);

	}

	public function testPayloadNeverReachesTheStyle(): void {

		if($this->connect(self::OWNER) === FALSE) {
			return;
		}

		foreach(self::PROPERTIES as $property) {

			$h = $this->render([$property => self::PAYLOAD]);

			$this->assertEquals(1, substr_count($h, '</style>'), $property.' piégé ne ferme pas le <style>');
			$this->assertFalse(str_contains($h, '<script>'), $property.' piégé n\'écrit aucun script');
			$this->assertFalse(str_contains($h, 'red;}'), $property.' piégé ne sort pas dans le rendu');

		}

		$h = $this->render(array_fill_keys(self::PROPERTIES, self::PAYLOAD));
		$this->assertEquals(1, substr_count($h, '</style>'), 'les cinq réglages piégés ensemble ne ferment pas le <style>');
		$this->assertTrue(str_contains($h, '--primary: #112233;'), 'une couleur refusée retombe sur la valeur en base');
		$this->assertTrue(str_contains($h, '--linkColor: #445566;'), 'une couleur de lien refusée retombe sur la valeur en base');
		$this->assertTrue(str_contains($h, 'family=Lato'), 'une police inconnue retombe sur la police en base');

		$h = $this->render(['customColor' => ['red;}</style>']]);
		$this->assertTrue(str_contains($h, '--primary: #112233;'), 'une couleur passée en tableau retombe sur la valeur en base');

	}

	public function testPreviewKeepsValidValues(): void {

		if($this->connect(self::OWNER) === FALSE) {
			return;
		}

		$font = \main\CustomizeUi::CUSTOM_FONTS[array_key_last(\main\CustomizeUi::CUSTOM_FONTS)];

		$h = $this->render([
			'customColor' => '#aa0011',
			'customBackground' => '#ffeedd',
			'customLinkColor' => '#00aa22',
			'customFont' => $font['value']
		]);

		$this->assertTrue(str_contains($h, '--primary: #aa0011;'), 'une vraie couleur passe dans l\'aperçu');
		$this->assertTrue(str_contains($h, '--background: #ffeedd;'), 'un vrai fond passe dans l\'aperçu');
		$this->assertTrue(str_contains($h, '--linkColor: #00aa22;'), 'une vraie couleur de lien passe dans l\'aperçu');
		$this->assertTrue(str_contains($h, '--customFont: '.$font['value'].';'), 'une police de la liste passe dans l\'aperçu');

		$h = $this->render(['customLinkColor' => '']);
		$this->assertTrue(str_contains($h, '--linkColor: var(--defaultLinkColor);'), 'une couleur de lien vide dit « pas de couleur de lien »');

	}

	public function testNoPreviewWithoutWriteAccess(): void {

		if($this->connect(self::OBSERVER) === FALSE) {
			return;
		}

		$h = $this->render(['customColor' => '#aa0011']);
		$this->assertTrue(str_contains($h, '--primary: #112233;'), 'sans droit d\'écriture, l\'adresse ne change rien');

	}

}
?>
