<?php
namespace main;

class DesignBlockTest extends \Test {

	/**
	 * Le constat d'une carte garde la forme que les écrans écrivaient à la main : un div, le texte nu, le geste en ligne
	 * à sa suite, une phrase par paragraphe pour un tableau, et sa classe de plus avant ses attributs. La valeur qui
	 * manque reste en span.
	 */
	public function testEmpty() {

		$this->assertEquals(
			<<<'HTML'
			<div class="util-empty">Aucune récolte</div>
			HTML,
			DesignUi::getEmpty('Aucune récolte')
		);

		$this->assertEquals(
			<<<'HTML'
			<div class="util-empty mb-2" id="vide">Aucune recherche<a href="/a" class="btn">Effacer</a></div>
			HTML,
			DesignUi::getEmpty('Aucune recherche', '<a href="/a" class="btn">Effacer</a>', ['class' => 'mb-2', 'id' => 'vide'])
		);

		$this->assertEquals(
			<<<'HTML'
			<div class="util-empty"><p>Une</p><p>Deux</p></div>
			HTML,
			DesignUi::getEmpty(['Une', 'Deux'])
		);

		$this->assertEquals(
			<<<'HTML'
			<span class="util-empty">À compléter</span>
			HTML,
			DesignUi::getEmptyValue('À compléter')
		);

	}

	/**
	 * L'adresse d'une tuile en lien est échappée : celle d'une liste filtrée porte plusieurs
	 * paramètres.
	 */
	public function testFigureEscapesItsUrl() {

		$h = DesignUi::getFigure('3', 'Aides', '/aid/admin/?verification=conflict&closed=1');

		$this->assertTrue(str_contains($h, 'href="/aid/admin/?verification=conflict&amp;closed=1"'), 'l\'adresse de la tuile n\'est pas échappée');

	}

	/**
	 * L'adresse de chaque valeur d'un jeton est échappée, pour la même raison.
	 */
	public function testChipDropdownEscapesItsUrls() {

		$h = DesignUi::getChipDropdown('Tout', [['/series?a=1&b=2', 'Une valeur', TRUE]]);

		$this->assertTrue(str_contains($h, 'href="/series?a=1&amp;b=2"'), 'l\'adresse d\'une valeur du jeton n\'est pas échappée');

	}

	/**
	 * L'adresse du retrait est échappée comme celle des valeurs.
	 */
	public function testChipDropdownClear() {

		$h = DesignUi::getChipDropdown('Bio', [['/series', 'Bio', TRUE]], TRUE, clear: '/series?a=1&b=2');
		$this->assertTrue(str_contains($h, 'href="/series?a=1&amp;b=2"'), 'l\'adresse du retrait n\'est pas échappée');

	}

	/**
	 * Ce qui précède les valeurs se pose sous le titre, et les gestes du pied de liste portent leurs attributs : un
	 * geste sans adresse agit par son data-ajax, et sa classe s'ajoute à dropdown-item.
	 *
	 * Le rendu attendu de ce test et du suivant s'écrit en nowdoc : en chaîne entre guillemets simples,
	 * ChipDropdownSentinel le compterait comme un jeton écrit à la main.
	 */
	public function testChipDropdownBeforeAndMore() {

		$this->assertEquals(
			<<<'HTML'
			<a class="util-chip" data-dropdown="bottom-start">Saison</a><div class="dropdown-list"><div class="dropdown-title">Changer</div><input name="q"><a href="/s" class="dropdown-item selected">2026</a><div class="dropdown-divider"></div><a href="/r" class="dropdown-item">Lien</a><a class="dropdown-item" data-ajax="/add" post-id="3">Ajouter</a><a class="dropdown-item mine" data-ajax="/remove">Retirer</a></div>
			HTML,
			DesignUi::getChipDropdown('Saison', [['/s', '2026', TRUE]], title: 'Changer', more: [['/r', 'Lien'], [NULL, 'Ajouter', ['data-ajax' => '/add', 'post-id' => 3]], [NULL, 'Retirer', ['class' => 'mine', 'data-ajax' => '/remove']]], before: '<input name="q">'),
			'le champ avant les valeurs, un lien, un geste en ajax et un geste qui porte sa classe'
		);

	}

	/**
	 * Le panneau reçoit son contenu rendu, et chaque classe s'ajoute à celle du jeton ou de la liste.
	 */
	public function testChipPanel() {

		$this->assertEquals(
			<<<'HTML'
			<a class="util-chip is-active" data-dropdown="bottom-end">Affichage</a><div class="dropdown-list util-soil-menu" id="m"><p>Réglages</p></div>
			HTML,
			DesignUi::getChipPanel('Affichage', '<p>Réglages</p>', TRUE, 'bottom-end', listAttributes: ['class' => 'util-soil-menu', 'id' => 'm']),
			'le jeton actif ouvre son panneau'
		);

		$this->assertEquals(
			<<<'HTML'
			<a class="util-chip is-solid mine" id="c" data-dropdown="bottom-start">Bio</a><div class="dropdown-list"><a href="/b" class="dropdown-item">Bio</a></div>
			HTML,
			DesignUi::getChipDropdown('Bio', [['/b', 'Bio', FALSE]], state: 'is-solid', attributes: ['class' => 'mine', 'id' => 'c']),
			'la forme du jeton précède sa classe, comme avant le passage par le panneau'
		);

	}

	/**
	 * Le h3 ne tombe qu'avec un titre vide : avec un titre, le bloc rend le même HTML qu'avant.
	 */
	public function testBlockEmptyTitle() {

		$this->assertEquals('<div class="util-block-cta"><h3>Aucune vente</h3><p>Une phrase.</p><div class="util-buttons"><a class="btn">Créer</a></div></div>', DesignUi::getBlockEmpty('Aucune vente', 'Une phrase.', '<a class="btn">Créer</a>', cta: TRUE), 'le bloc avec titre, phrase et geste');
		$this->assertEquals('<div class="util-block-empty"><h3>Aucune vente</h3></div>', DesignUi::getBlockEmpty('Aucune vente'), 'le bloc avec son seul titre');
		$this->assertEquals('<div class="util-block-empty"><p>Une phrase.</p></div>', DesignUi::getBlockEmpty('', 'Une phrase.'), 'sans titre, la phrase seule');

	}

	/**
	 * Les écrans qui écrivaient leur bloc à la main pour un id, une marge, deux phrases ou une info après
	 * le geste le rendent par le helper : la classe s'ajoute à celle du bloc, les autres attributs suivent
	 * et s'échappent, une phrase vide du tableau ne pose pas de p.
	 */
	public function testBlockEmptyAttributes() {

		$this->assertEquals('<div class="util-block-empty mt-1" id="none" onrender="watch(this, &#039;/check&#039;)"><h3>Titre</h3><p>Une.</p><p>Deux.</p><div class="util-buttons"><a class="btn">Créer</a></div><div class="form-info">Info</div></div>', DesignUi::getBlockEmpty('Titre', ['Une.', '', 'Deux.'], '<a class="btn">Créer</a>', attributes: ['id' => 'none', 'class' => 'mt-1', 'onrender' => 'watch(this, \'/check\')'], after: '<div class="form-info">Info</div>'), 'plusieurs phrases, attributs et suite');
		$this->assertEquals('<div class="util-block-cta" data-pile-width="20"><h3>Titre</h3></div>', DesignUi::getBlockEmpty('Titre', [], cta: TRUE, attributes: ['data-pile-width' => 20]), 'un tableau vide ne pose rien, un attribut entier se rend');

	}

}
?>
