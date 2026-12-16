<?php
namespace structure;

/**
 * Le bouton d'une astuce mène là où l'astuce le dit, pas là où l'URL le demande.
 *
 * `/structure/tip:click` redirigeait vers son paramètre redirect tel quel : un lien portant un
 * identifiant d'astuce valide déposait l'utilisateur sur n'importe quel site. La cible vit
 * désormais dans `TipLib::getLink()`, et le lien du bouton ne porte plus que l'identifiant.
 *
 * Une installation sans réseau des tutoriels, comme la copie publique du dépôt, qui reçoit
 * `LearningSetting::STRUCTURE_TUTORIAL` vide (`#[\ClosedSource]`), mène ses liens d'aide aux leçons de la
 * production (`HelpUi::url()`) : c'est le seul autre site admis.
 *
 * Lancement : dev/test package=structure file=TipLink
 */
class TipLinkTest extends \Test {

	public function testEveryLinkStaysOnTheSiteOrIsTheKnownExternalOne(): void {

		$help = (\learning\LearningSetting::$structureTutorial === NULL) ? \main\MainSetting::$productionOrigin.'/' : NULL;

		foreach(TipLib::getList() as $tip) {

			$link = TipLib::getLink($tip);

			if($link === NULL) {
				continue;
			}

			$this->assertTrue(
				(\Lime::isSameSite($link) or $link === \main\MainSetting::URL_PHOTOS or ($help !== NULL and str_starts_with($link, $help))),
				$tip.' mène sur le site, vers les photos libres de droit ou vers l\'aide de la production : '.$link
			);

		}

	}

	public function testTheKnownLinks(): void {

		$this->assertEquals(\learning\HelpUi::url('cagnottes-utiliser'), TipLib::getLink('selling-wallet'));
		$this->assertEquals(\learning\HelpUi::url('banque-rattacher'), TipLib::getLink('accounting-cashflow-attach'));
		$this->assertEquals(\main\MainSetting::URL_PHOTOS, TipLib::getLink('selling-photo'));
		$this->assertEquals(NULL, TipLib::getLink('sequence-weeks'), 'une astuce sans bouton n\'a pas de lien');
		$this->assertEquals(NULL, TipLib::getLink('zz-inconnue'), 'un identifiant inconnu non plus');

	}

}
?>
