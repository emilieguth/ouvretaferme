<?php
namespace main;

class DesignGestureTest extends \Test {

	/**
	 * L'adresse du bouton de création est échappée, elle porte souvent plusieurs paramètres, et une
	 * classe passée par l'appelant rejoint celles du bouton : un second attribut class serait ignoré.
	 */
	public function testCreateButtonEscapesTheUrlAndKeepsOneClass() {

		$h = DesignUi::getCreateButton('/liste?a=1&b=2', 'Nouveau', attributes: ['class' => 'dropdown-toggle']);

		$this->assertTrue(str_contains($h, 'href="/liste?a=1&amp;b=2"'), 'l\'adresse du bouton n\'est pas échappée');
		$this->assertEquals(1, preg_match('/^<a [^>]*>/', $h, $match), 'le bouton n\'est pas un lien');
		$this->assertEquals(1, preg_match_all('/\bclass="/', $match[0]), 'le bouton porte plusieurs attributs class');
		$this->assertEquals(1, preg_match('/class="btn btn-secondary dropdown-toggle"/', $match[0]), 'la classe passée par l\'appelant est perdue');

	}

	/**
	 * Le data-tab d'un onglet est échappé : Lime.Tab le compare à celui du panneau, une valeur
	 * calculée ne doit pas casser l'attribut.
	 */
	public function testTabItemEscapesItsTab() {

		$h = DesignUi::getTabItem('a"b', 'Onglet');

		$this->assertTrue(str_contains($h, 'data-tab="a&quot;b"'), 'le data-tab de l\'onglet n\'est pas échappé');

		$h = DesignUi::getTabItem('a', 'Onglet', id: 'tab-"a', onSelect: 'Other.go("a")');

		$this->assertTrue(str_contains($h, 'id="tab-&quot;a"'), 'l\'identifiant de l\'onglet n\'est pas échappé');
		$this->assertTrue(str_contains($h, 'onclick="Lime.Tab.select(this); Other.go(&quot;a&quot;)"'), 'le geste enchaîné ne suit pas le choix de l\'onglet');

	}

	/**
	 * La roue pose ses attributs échappés sur le bouton, leur classe rejoignant la sienne, sa classe de liste
	 * sur la liste, et sur un fond sombre la couleur claire remplace la primaire au lieu de s'y ajouter.
	 */
	public function testGearCarriesItsAttributes() {

		$h = DesignUi::getGear('<a class="dropdown-item">A</a>', listClass: 'my-list', placement: 'bottom-start', attributes: ['data-menu' => 'a"b', 'class' => 'my-gear'], onDark: TRUE);

		$this->assertEquals(1, preg_match('/^<button [^>]*>/', $h, $match), 'la roue n\'est pas un bouton');
		$this->assertTrue(str_contains($match[0], 'data-menu="a&quot;b"'), 'l\'attribut de la roue n\'est pas échappé');
		$this->assertTrue(str_contains($match[0], 'data-dropdown="bottom-start"'), 'le placement est perdu');
		$this->assertEquals(1, preg_match_all('/\bclass="/', $match[0]), 'la roue porte plusieurs attributs class');
		$this->assertTrue(str_contains($match[0], 'class="btn btn-transparent-light dropdown-toggle my-gear"'), 'la couleur claire ne remplace pas la primaire, ou la classe passée est perdue');
		$this->assertTrue(str_contains($h, '<div class="dropdown-list my-list">'), 'la classe de la liste est perdue');

	}

	/**
	 * Une valeur NULL pose un filet, une valeur sans adresse n'a pas de href, et la classe d'un item ou du
	 * jeton rejoint la sienne : un second attribut class serait ignoré.
	 */
	public function testChipDropdownCarriesDividersAndAttributes() {

		$h = DesignUi::getChipDropdown('Jeton', [
			['/a?x=1&y=2', 'A', TRUE, NULL, ['class' => 'is-closed']],
			NULL,
			[NULL, 'B', FALSE, NULL, ['onclick' => 'Go("b")', 'data-key' => 'b']],
		], placement: 'bottom-end', attributes: ['class' => 'my-chip', 'id' => 'chip']);

		$this->assertEquals(1, preg_match('/^<a [^>]*>/', $h, $match), 'le jeton n\'est pas un lien');
		$this->assertEquals(1, preg_match_all('/\bclass="/', $match[0]), 'le jeton porte plusieurs attributs class');
		$this->assertTrue(str_contains($match[0], 'class="util-chip my-chip"') and str_contains($match[0], 'id="chip"') and str_contains($match[0], 'data-dropdown="bottom-end"'), 'les attributs du jeton sont perdus');
		$this->assertTrue(str_contains($h, '<a href="/a?x=1&amp;y=2" class="dropdown-item selected is-closed">A</a>'), 'l\'item ne porte pas sa classe ou son adresse échappée');
		$this->assertTrue(str_contains($h, '<div class="dropdown-divider"></div><a class="dropdown-item" onclick="Go(&quot;b&quot;)" data-key="b">B</a>'), 'le filet ou l\'item sans adresse sont perdus');

	}

	/**
	 * La bascule ferme sur le bloc qu'on lui nomme : un emplacement d'un deck à plusieurs se déplie
	 * seul, sans ouvrir tout le deck.
	 */
	public function testDeckToggleClosesOnItsContainer() {

		$this->assertTrue(str_contains(DesignUi::getDeckToggle(), 'closest(&quot;.util-deck&quot;)'), 'la bascule ne ferme pas sur util-deck');
		$this->assertTrue(str_contains(DesignUi::getDeckToggle('util-deck-slot'), 'closest(&quot;.util-deck-slot&quot;)'), 'la bascule ignore le conteneur passé');

	}

	/**
	 * Un pli a un seul arrêt de Tab, son chevron, et une pression n'y bascule qu'une fois. La bascule est sur la tête,
	 * où le clic du bouton remonte, ou sur le bouton quand la tête porte des gestes, jamais aux deux endroits.
	 */
	public function testDeckFoldHasOneTabStop() {

		$toggle = DesignUi::getDeckToggle();
		$href = 'href="/page" data-ajax="/page"';

		foreach([
			'toggle' => [DesignUi::getDeckHeadVisual('', 'Titre', aside: 'Aside', toggle: $toggle), 'button', TRUE, FALSE],
			'fold' => [DesignUi::getDeckHeadVisual('', 'Titre', aside: 'Aside', fold: $toggle), 'button', FALSE, TRUE],
			'fold vers une page' => [DesignUi::getDeckHeadVisual('', 'Titre', aside: 'Aside', fold: $href), 'a', FALSE, FALSE],
		] as $name => [$h, $tag, $onHead, $onChevron]) {

			$head = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$h, LIBXML_NOERROR)->body->firstElementChild;
			$chevron = $head->querySelector('.util-deck-chevron');

			$this->assertEquals($tag, $chevron->localName, $name.' : la balise du chevron');
			$this->assertEquals([$onHead, $onChevron], [$head->hasAttribute('onclick'), $chevron->hasAttribute('onclick')], $name.' : la bascule est sur la tête ou sur le chevron');
			$this->assertEquals($onHead, $head->classList->contains('util-deck-head-toggle'), $name.' : le repère de la tête qui bascule');
			$this->assertEquals(($tag === 'button') ? 'button' : NULL, $chevron->getAttribute('type'), $name.' : un clic sur le chevron n\'envoie pas le formulaire qui porte le bloc');
			$this->assertEquals(($tag === 'button') ? 1 : 2, $head->querySelectorAll('a[href], button')->length, $name.' : les arrêts de Tab de la tête');

		}

	}

	/**
	 * Une tête qui bascule n'est ni un lien ni un dépliable à gestes : combinée à l'un d'eux, elle
	 * mènerait ailleurs ou poserait deux ouvreurs sur un clic.
	 */
	public function testDeckHeadToggleExcludesUrlAndFold() {

		foreach([
			'url' => fn() => DesignUi::getDeckHeadVisual('', 'Titre', url: '/page', toggle: DesignUi::getDeckToggle()),
			'arrowUrl' => fn() => DesignUi::getDeckHeadVisual('', 'Titre', arrowUrl: '/page', toggle: DesignUi::getDeckToggle()),
			'fold' => fn() => DesignUi::getDeckHeadVisual('', 'Titre', fold: DesignUi::getDeckToggle(), toggle: DesignUi::getDeckToggle()),
		] as $name => $render) {

			try {
				$render();
				$this->assertFail('toggle accepte '.$name);
			} catch(\Exception $e) {
				$this->assertEquals('A toggle goes without url, arrowUrl nor fold', $e->getMessage(), 'toggle avec '.$name.' lève une autre erreur');
			}

		}

	}

}
?>
