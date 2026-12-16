<?php
namespace cash;

/**
 * Sur hier, une archive de caisse ne se génère ni ne se télécharge (décidé le 2026-11-29, `MainSetting::$archiveOpen`) :
 * sa signature est celle de la production, que les clés propres à hier ne vérifient pas. La création et le
 * téléchargement passent par `ModulePage`, qui demande `acceptCreate()` et `acceptRead()` à l'élément : c'est là que le
 * refus se joue. La ligne du bloc de hier qui ferme les archives est lue par le test du package selling.
 *
 * Lancement : dev/test package=cash file=ArchiveYesterday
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

		$this->assertTrue($this->archiveOpenInitial, 'hors de hier, les archives se génèrent et se téléchargent');

		$this->assertTrue(new Archive()->acceptCreate(), 'une archive de caisse se génère');
		$this->assertTrue(new Archive()->acceptRead(), 'une archive de caisse se télécharge');

	}

	public function testClosedOnYesterday(): void {

		\main\MainSetting::$archiveOpen = FALSE;

		$this->assertFalse(new Archive()->acceptCreate(), 'sur hier, une archive de caisse ne se génère pas');
		$this->assertFalse(new Archive()->acceptRead(), 'sur hier, une archive de caisse ne se télécharge pas');

	}

}
?>
