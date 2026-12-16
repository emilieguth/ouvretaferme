<?php
namespace selling;

/**
 * Sur hier, une archive de ventes ne se génère ni ne se télécharge (décidé le 2026-11-29, `MainSetting::$archiveOpen`) :
 * sa signature est celle de la production, que les clés propres à hier ne vérifient pas. La création et le
 * téléchargement passent par `ModulePage`, qui demande `acceptCreate()` et `acceptRead()` à l'élément : c'est là que le
 * refus se joue. L'archive de caisse a le même test dans son package.
 *
 * Lancement : dev/test package=selling file=ArchiveYesterday
 */
class ArchiveYesterdayTest extends \Test {

	private bool $archiveOpenInitial;

	public function setUp(): void {
		$this->archiveOpenInitial = \main\MainSetting::$archiveOpen;
	}

	public function tearDown(): void {
		\main\MainSetting::$archiveOpen = $this->archiveOpenInitial;
	}

	public function testOpenOutsideYesterday(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertTrue($this->archiveOpenInitial, 'hors de hier, les archives se génèrent et se téléchargent');

		$this->assertTrue(new Archive()->acceptCreate(), 'une archive de ventes se génère');
		$this->assertTrue(new Archive()->acceptRead(), 'une archive de ventes se télécharge');

	}

	public function testClosedOnYesterday(): void {

		$lime = file_get_contents(LIME_DIRECTORY.'/main/Lime.s.php');
		$block = substr($lime, strpos($lime, 'if(LIME_ENV === ENV_YESTERDAY) {'));
		$block = substr($block, 0, strpos($block, "\n}\n"));

		// Une ligne entière, qu'un commentaire posé devant ne laisse pas passer
		$this->assertEquals(1, preg_match('/^\t\\\\main\\\\MainSetting::\$archiveOpen = FALSE;$/m', $block), 'hier ferme les archives');

		\main\MainSetting::$archiveOpen = FALSE;

		$this->assertFalse(new Archive()->acceptCreate(), 'sur hier, une archive de ventes ne se génère pas');
		$this->assertFalse(new Archive()->acceptRead(), 'sur hier, une archive de ventes ne se télécharge pas');

	}

}
?>
