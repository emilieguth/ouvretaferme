<?php
namespace structure;

/**
 * L'adresse d'une ferme s'écrit échappée dans les liens qu'un groupe pose sur ses fermes membres.
 *
 * Ces méthodes reçoivent `Structure['url']` sans savoir qui l'a posée : la page du groupe y met une
 * adresse interne, mais la colonne porte le site que l'administrateur de la ferme a saisi. Un `href`
 * échappe donc toute adresse que le code n'a pas bâtie lui-même, sans quoi
 * `https://a.fr/"><img src=x onerror=…>` fermerait l'attribut et ouvrirait une balise, dans la bulle de
 * la carte que `communityMap.js` injecte par `setHTML()` comme dans l'en-tête d'une ferme.
 *
 * Le tableau des membres (`getMembersManage()`) échappe son lien de la même façon sans être rendu ici :
 * il demande un groupe, ses rôles, ses invitations et ses sous-groupes, et son lien est la même
 * concaténation que les deux autres.
 *
 * Décor : aucun. Les fermes sont montées en mémoire, rien n'est lu ni écrit en base.
 *
 * Lancement : dev/test package=structure file=CommunityUrlEscape
 */
class CommunityUrlEscapeTest extends \Test {

	const URL = 'https://a.fr/"><img src=x onerror=zzXss=1>';

	private function getStructureTrapped(): Structure {

		return new Structure([
			'id' => 1,
			'name' => 'Ferme piégée',
			'logo' => NULL,
			'defaultLogo' => 1,
			'legalCity' => NULL,
			'url' => self::URL,
			'eSystem' => new System([
				'place' => 'Lyon',
				'placeLngLat' => [4.8357, 45.764]
			])
		]);

	}

	public function testMapPopupEscapesUrl(): void {

		$html = new StructureNetworkUi()->getMap(new \Collection([1 => $this->getStructureTrapped()]), 1);

		preg_match('/data-points="([^"]*)"/', $html, $match);
		$points = json_decode(html_entity_decode($match[1] ?? '[]'), TRUE);

		$this->assertEquals(1, count($points), 'la ferme est sur la carte');

		$popup = $points[0]['popup'] ?? '';

		$this->assertTrue(str_contains($popup, 'href="'.encode(self::URL).'"'), 'la bulle pose l\'adresse échappée dans son lien');
		$this->assertFalse(str_contains($popup, '"><img'), 'l\'adresse ne ferme jamais l\'attribut');

	}

	public function testGroupPanelEscapesUrl(): void {

		$eStructure = $this->getStructureTrapped();

		$html = new \ReflectionMethod(StructureCommunityUi::class, 'getGroupPanel')->invoke(NULL, $eStructure, '', url: $eStructure['url']);

		$this->assertTrue(str_contains($html, 'href="'.encode(self::URL).'"'), 'l\'en-tête de la ferme pose l\'adresse échappée dans son lien');
		$this->assertFalse(str_contains($html, '"><img'), 'l\'adresse ne ferme jamais l\'attribut');

	}

}
?>
