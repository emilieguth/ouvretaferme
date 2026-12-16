<?php
namespace shop;

/**
 * L'aperçu d'une boutique lit dans l'adresse les couleurs en cours et les écrit dans un `<style>`
 * (`ShopTemplate::getStyles()`). Un lien piégé envoyé au producteur ne doit pas pouvoir y écrire
 * une règle : chaque couleur refusée par son type retombe sur la valeur en base. Le texte rendu
 * est ici le contrat, celui de l'échappement.
 *
 * Aucune écriture : la boutique est un élément posé à la main sur F1, dont l'administrateur du
 * décor est le seul compte connecté pendant chaque cas.
 *
 * Lancement : dev/test package=shop file=ShopStyle
 */
class ShopStyleTest extends \Test {

	const STRUCTURE = \structure\FixtureLib::F1;
	const OWNER = 'decor.f1.admin@example.org';
	const OBSERVER = 'decor.f1.observateur@example.org';

	const PAYLOADS = [
		'red;}</style><script>x</script>',
		'red;} body{display:none'
	];

	const PROPERTIES = ['customColor', 'customBackground'];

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

		$data = new \stdClass();
		$data->eShop = new Shop([
			'structure' => \structure\StructureLib::getById(self::STRUCTURE),
			'status' => Shop::OPEN,
			'customColor' => '#112233',
			'customBackground' => '#fafafa',
			'customFont' => NULL,
			'customTitleFont' => NULL
		]);

		$template = new ShopTemplate();
		$template->setData($data);

		return $template->getStyles();

	}

	public function testPayloadNeverReachesTheStyle(): void {

		if($this->connect(self::OWNER) === FALSE) {
			return;
		}

		foreach(self::PROPERTIES as $property) {

			foreach(self::PAYLOADS as $payload) {

				$h = $this->render([$property => $payload]);

				$this->assertEquals(1, substr_count($h, '</style>'), $property.' piégé ne ferme pas le <style>');
				$this->assertFalse(str_contains($h, '<script>'), $property.' piégé n\'écrit aucun script');
				$this->assertFalse(str_contains($h, 'red;}'), $property.' piégé ne sort pas dans le rendu');
				$this->assertFalse(str_contains($h, 'display:none'), $property.' piégé n\'écrit aucune règle');

			}

		}

		$h = $this->render(array_fill_keys(self::PROPERTIES, self::PAYLOADS[1]));
		$this->assertTrue(str_contains($h, '--secondary: #112233 !important;'), 'une couleur refusée retombe sur la valeur en base');
		$this->assertTrue(str_contains($h, '--background: #fafafa !important;'), 'un fond refusé retombe sur la valeur en base');

		$h = $this->render(['customColor' => ['red;}</style>']]);
		$this->assertTrue(str_contains($h, '--secondary: #112233 !important;'), 'une couleur passée en tableau retombe sur la valeur en base');

	}

	public function testPreviewKeepsValidValues(): void {

		if($this->connect(self::OWNER) === FALSE) {
			return;
		}

		$h = $this->render([
			'customColor' => '#aa0011',
			'customBackground' => '#ffeedd'
		]);

		$this->assertTrue(str_contains($h, '--secondary: #aa0011 !important;'), 'une vraie couleur passe dans l\'aperçu');
		$this->assertTrue(str_contains($h, '--background: #ffeedd !important;'), 'un vrai fond passe dans l\'aperçu');

		$h = $this->render(['customColor' => '', 'customBackground' => '']);
		$this->assertFalse(str_contains($h, '--secondary:'), 'une couleur vide dit « pas de couleur »');
		$this->assertTrue(str_contains($h, '--background: '.ShopSetting::BACKGROUND_DEFAULT.' !important;'), 'un fond vide dit « fond par défaut »');

	}

	public function testNoPreviewWithoutWriteAccess(): void {

		if($this->connect(self::OBSERVER) === FALSE) {
			return;
		}

		$h = $this->render(['customColor' => '#aa0011']);
		$this->assertTrue(str_contains($h, '--secondary: #112233 !important;'), 'sans droit d\'écriture, l\'adresse ne change rien');

	}

}
?>
