<?php
namespace main;

/**
 * La règle que l'application donne à `SentinelLib::isExport()` et `isRemovedByExport()` (`main/Lime.s.php`) :
 * `.github/` et `.claude/` sont privés, mais l'export réécrit une partie de chacun à son chemin, donc un fichier
 * de ces deux répertoires présent sur le disque est publié, et un fichier absent est retiré. Un fichier privé
 * ailleurs le reste, sur le disque ou non : l'export ne republie rien de privé hors de ces deux répertoires.
 *
 * Les chemins présents sont ceux que l'export écrit (`.claude/open-source/kit.py`, `OUTILS`, et le `.github/` du
 * dépôt public), pour que le test dise la même chose dans le dépôt de l'équipe et dans la copie publiée.
 *
 * Lancement : dev/test package=main file=ExportPrivate
 */
class ExportPrivateTest extends \Test {

	public function testRewrittenDirectories(): void {

		// La closure ne se lit que par son remplacement : elle se remet aussitôt pour les tests qui suivent.
		$isPrivate = \dev\SentinelLib::setExportPrivate(NULL);
		\dev\SentinelLib::setExportPrivate($isPrivate);

		$this->assertTrue($isPrivate !== NULL,'l\'application déclare ce que l\'export garde privé');

		foreach(['.claude/revue-pr/fonctions.php', '.claude/open-source/gitleaks.toml', '.github/dependabot.yml'] as $path) {
			$this->assertTrue(is_file(LIME_DIRECTORY.'/'.$path), $path.' est écrit par l\'export, le test ne prouve rien sans lui');
			$this->assertTrue(MainSetting::isExportPrivate($path), $path.' est privé dans le dépôt de l\'équipe');
			$this->assertFalse($isPrivate($path), $path.' présent sur le disque est publié');
		}

		$this->assertTrue($isPrivate('.claude/retire-par-l-export.py'), 'un fichier de .claude/ absent est retiré par l\'export');
		$this->assertTrue($isPrivate('.github/workflows/retire-par-l-export.yml'), 'un fichier de .github/ absent est retiré par l\'export');
		$this->assertTrue($isPrivate('connector/brevo/Brevo.s.php'), 'un fichier privé hors de .claude/ et .github/ le reste, présent ou non');
		$this->assertFalse($isPrivate('main/Lime.s.php'), 'un fichier publié ne devient pas privé');

	}

}
?>
