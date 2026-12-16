<?php
namespace main;

/**
 * La tête d'un écran de structure ou de groupe (`DesignUi::getMasthead()`), qui n'est pas la bande d'un
 * réseau ou d'une AMAP (`DesignUi::getPageMasthead()`), et leurs gestes : regroupés en barre dans la
 * bande et dans la tête d'un groupe, gardés dans celle d'un écran de structure (`withGestures: FALSE`).
 *
 * Les gestes se retrouvent en lisant le texte exact que `getPageHeader()` rend autour d'eux : la
 * boîte `util-page-header-aside`, puis un commentaire par emplacement. Une classe ajoutée à la boîte
 * ou un emplacement renommé ferait échouer cette lecture sans aucune erreur, et les gestes resteraient
 * dans la tête au lieu de passer dans la barre. Le test fixe donc l'arbre rendu.
 *
 * Lancement : dev/test package=main file=PageMasthead
 */
class PageMastheadTest extends \Test {

	const string TITLE = 'Collecte de mars';
	const string TOOLS = '<a class="btn btn-outline-secondary tools-gesture">Envoyer</a>';
	const string CREATE = '<a class="btn btn-secondary create-gesture">Terminer</a>';
	const string SETTINGS = '<a class="btn btn-outline-secondary settings-gesture">Réglages</a>';

	private function parseMasthead(string $html): \Dom\Element {
		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR)->body->firstElementChild;
	}

	public function testGesturesLeaveTheHeader(): void {

		$masthead = $this->parseMasthead(DesignUi::getPageMasthead(DesignUi::getPageHeader(self::TITLE, tools: self::TOOLS, create: self::CREATE, settings: self::SETTINGS)));

		$this->assertEquals(0, $masthead->querySelectorAll('.util-page-header .util-page-header-aside')->length, 'la tête garde ses gestes, la bande n\'a pas reconnu la boîte que rend getPageHeader()');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-actions > .util-masthead-bar')->length, 'les outils et la roue ne passent pas dans la barre');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-bar > .tools-gesture')->length, 'les outils ne sont pas dans la barre');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-bar > .settings-gesture')->length, 'la roue n\'est pas dans la barre');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-actions > .util-masthead-bar + .create-gesture')->length, 'la création ne suit pas la barre');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-page-header h1')->length, 'le titre ne reste pas dans la tête');

	}

	public function testCreateAloneHasNoBar(): void {

		$masthead = $this->parseMasthead(DesignUi::getPageMasthead(DesignUi::getPageHeader(self::TITLE, create: self::CREATE)));

		$this->assertEquals(0, $masthead->querySelectorAll('.util-page-header .util-page-header-aside')->length, 'la tête garde la création');
		$this->assertEquals(0, $masthead->querySelectorAll('.util-masthead-bar')->length, 'une barre s\'ouvre sans outil ni roue');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-actions > .create-gesture')->length, 'la création n\'est pas dans la boîte des gestes');

	}

	public function testGesturesStayInTheHeader(): void {

		$masthead = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE, tools: self::TOOLS, create: self::CREATE, settings: self::SETTINGS), withGestures: FALSE));

		$this->assertEquals(1, $masthead->querySelectorAll('.util-page-header > .util-page-header-aside')->length, 'la tête ne garde pas ses gestes');
		$this->assertEquals(3, $masthead->querySelectorAll('.util-page-header-aside > .btn')->length, 'les trois gestes ne restent pas dans la boîte de la tête');
		$this->assertEquals(0, $masthead->querySelectorAll('.util-masthead-actions')->length, 'la tête ouvre une boîte de gestes à côté d\'elle');
		$this->assertEquals(0, $masthead->querySelectorAll('.util-masthead-bar')->length, 'la tête soude les outils et la roue');

	}

	public function testElementGathersGestures(): void {

		$masthead = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE, tools: self::TOOLS, create: self::CREATE, settings: self::SETTINGS)));

		$this->assertEquals(0, $masthead->querySelectorAll('.util-page-header .util-page-header-aside')->length, 'la tête d\'un groupe garde ses gestes');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-actions > .util-masthead-bar > .tools-gesture + .settings-gesture')->length, 'les outils et la roue ne passent pas dans la barre');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead-actions > .util-masthead-bar + .create-gesture')->length, 'la création ne suit pas la barre');

	}

	public function testElementIsNotTheBand(): void {

		$masthead = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE)));

		$this->assertEquals(0, $masthead->querySelectorAll('.util-page-hero')->length + ($masthead->classList->contains('util-page-hero') ? 1 : 0), 'la tête d\'un écran de structure porte la bande des pages publiques');
		$this->assertTrue($masthead->classList->contains('util-masthead'), 'la tête n\'est pas util-masthead');
		$this->assertEquals(1, $masthead->querySelectorAll('.util-masthead > .container > .util-masthead-head > .util-page-band')->length, 'la tête ne pose pas son contenu dans son .container');
		$this->assertEquals(0, $masthead->querySelectorAll('.container .container')->length, 'la tête imbrique deux .container');
		$this->assertEquals(0, $masthead->querySelectorAll('.util-masthead-thumb')->length, 'la tête pose une vignette');

	}

	public function testElementCarriesClassAndStyle(): void {

		$masthead = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE), class: 'structure-template-main-title util-masthead-community util-masthead-bordered', style: ' style="--community: #123456"'));

		$this->assertEquals('util-masthead structure-template-main-title util-masthead-community util-masthead-bordered', $masthead->getAttribute('class'), 'la classe du nœud ne se pose pas sur la tête');
		$this->assertEquals('--community: #123456', $masthead->getAttribute('style'), 'le style du nœud ne se pose pas sur la tête');

	}

	public function testBackWithoutUrlIsAButton(): void {

		$button = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE, back: NULL)));

		$this->assertEquals(1, $button->querySelectorAll('button[type="button"][onclick="history.back();"].util-page-header-back')->length, 'le retour par l\'historique n\'est pas un bouton, Tab ne l\'atteint pas');
		$this->assertEquals(0, $button->querySelectorAll('a.util-page-header-back')->length, 'le retour par l\'historique reste un lien sans adresse');

		$link = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE, back: '/retour')));

		$this->assertEquals(1, $link->querySelectorAll('a[href="/retour"].util-page-header-back')->length, 'un retour qui a une adresse n\'est plus un lien');

	}

	public function testKickerFollowsTheNamedBack(): void {

		foreach(['a' => '/retour', 'button' => NULL] as $tag => $back) {

			$masthead = $this->parseMasthead(DesignUi::getMasthead(DesignUi::getPageHeader(self::TITLE, back: $back, backLabel: 'Aides', kicker: 'Subvention')));

			$this->assertEquals(1, $masthead->querySelectorAll('.util-page-header-main > '.$tag.'.util-page-header-back + .util-page-header-kicker + h1')->length, 'la ligne au-dessus du titre ne suit pas un retour nommé en '.$tag);

		}

	}

	public function testHeaderWithoutGestures(): void {

		$masthead = $this->parseMasthead(DesignUi::getPageMasthead(DesignUi::getPageHeader(self::TITLE)));

		$this->assertEquals(0, $masthead->querySelectorAll('.util-masthead-actions')->length, 'une boîte de gestes s\'ouvre sans geste');

	}

}
?>
