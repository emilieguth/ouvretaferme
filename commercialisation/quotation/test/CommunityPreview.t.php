<?php
namespace quotation;

/**
 * Le rendu de l'aperçu des réglages d'un groupe (`CommunityUi::getPreview()`).
 *
 * Trois décisions de forme y sont prises à partir de la seule donnée, et aucune ne se voit
 * dans le calcul : la colonne « Fermes écartées » n'existe que si une ligne la remplit, le
 * tableau s'arrête à `PREVIEW_ROWS` lignes, et ce qu'il coupe est résumé par une dernière
 * ligne qui le borne. Elles ont été arbitrées sur des mesures d'écran — 60 lignes et
 * 10 486 px de haut à 375 px avant le plafond — et rien d'autre ne les retient.
 *
 * Test purement unitaire : les lignes sont construites à la main, `getPreview()` ne lisant
 * que le tableau qu'on lui donne.
 *
 * Lancement : dev/test package=quotation file=CommunityPreview
 */
class CommunityPreviewTest extends \Test {

	/**
	 * Une ligne d'aperçu, à la forme que `ReferenceLib::simulateCommunity()` rend.
	 */
	private function row(string $name, float $before, float $after, int $dropped = 0): array {

		return [
			'eQuotation' => new Quotation([
				'name' => $name,
				'unit' => new \product\Unit(['singular' => 'kg', 'short' => 'kg']),
			]),
			'structures' => 12,
			'dropped' => $dropped,
			'mean' => 10.0,
			'before' => $before,
			'after' => $after,
		];

	}

	/**
	 * Le cas du filtre par ratio : chaque ligne compte les fermes qu'il retire, la colonne a
	 * donc un contenu et la grille garde ses six pistes. Le prix écarté, lui, n'est jamais
	 * écrit : l'administrateur du groupe voit la liste des fermes qui contribuent.
	 */
	public function testDroppedColumnIsShownWhenSomeRowFillsIt(): void {

		$html = new CommunityUi()->getPreview([
			$this->row('Haricot vert', 9.96, 9.69, 1),
			$this->row('Chou rave', 2.09, 2.26, 2),
		], TRUE, '2026-09-10');

		$htmlWithout = new CommunityUi()->getPreview([
			$this->row('Haricot vert', 9.96, 9.69),
			$this->row('Chou rave', 2.09, 2.26),
		], TRUE, '2026-09-10');

		$this->assertDiffer($htmlWithout, $html, 'la colonne paraît dès qu\'une ligne la remplit');

	}

	/**
	 * Le cas des déciles : ils déplacent le prix sans désigner de valeur, et une colonne
	 * vide sur toute sa hauteur n'est pas une information — elle disparaît, pistes
	 * comprises.
	 */
	public function testDroppedColumnDisappearsWhenNoRowFillsIt(): void {

		$html = new CommunityUi()->getPreview([
			$this->row('Piment', 15.34, 14.29),
			$this->row('Blette', 4.30, 4.10),
		], TRUE, '2026-09-10');

		$htmlWith = new CommunityUi()->getPreview([
			$this->row('Piment', 15.34, 14.29, 1),
			$this->row('Blette', 4.30, 4.10),
		], TRUE, '2026-09-10');

		$this->assertDiffer($htmlWith, $html, 'aucune ligne ne la remplit, la colonne part');

	}

	/**
	 * Une ligne sans ferme écartée au milieu de lignes qui en portent garde le tiret : c'est
	 * là, et seulement là, qu'il distingue quelque chose.
	 */
	public function testDashOnlyMarksARowThatDiffersFromItsNeighbours(): void {

		$html = new CommunityUi()->getPreview([
			$this->row('Haricot vert', 9.96, 9.69, 1),
			$this->row('Piment', 15.34, 14.29),
		], TRUE, '2026-09-10');

		$this->assertTrue(str_contains($html, '>-<'), 'la seconde ligne porte le tiret');

	}

	/**
	 * Le plafond, et la ligne qui borne ce qu'il coupe.
	 *
	 * Le nombre restant et le plus gros écart se dérivent de la donnée : les figer les
	 * ferait mentir au premier réglage qui change.
	 */
	public function testTableStopsAtTheCapAndSaysWhatItLeavesOut(): void {

		$rows = [];

		// Soixante lignes déjà triées par écart décroissant, comme simulateCommunity() les
		// rend : de 0,60 € pour la première à 0,01 € pour la dernière.
		for($index = 60; $index >= 1; $index--) {
			$rows[] = $this->row('Cotation '.$index, 10.0, 10.0 - $index / 100);
		}

		$html = new CommunityUi()->getPreview($rows, TRUE, '2026-09-10');

		$this->assertTrue(str_contains($html, 'Cotation 46 '), 'la quinzième est rendue');
		$this->assertFalse(str_contains($html, 'Cotation 45 '), 'la seizième ne l\'est pas');

		// 60 − 15 = 45 restantes, dont la plus forte est la seizième : 45 centimes d'écart.
		$this->assertTrue(str_contains($html, '0,45'), 'le reste est borné par le plus gros écart qu\'il cache');

	}

	/**
	 * Sous le plafond, aucune ligne de pied : elle annoncerait un reste qui n'existe pas. Une
	 * ligne de plus n'est pas rendue, seul son pied distingue donc les deux tableaux.
	 */
	public function testNoFooterBelowTheCap(): void {

		$rows = [];

		for($index = 1; $index <= CommunityUi::PREVIEW_ROWS; $index++) {
			$rows[] = $this->row('Cotation '.$index, 10.0, 9.5);
		}

		$html = new CommunityUi()->getPreview($rows, TRUE, '2026-09-10');

		$rows[] = $this->row('Cotation '.(CommunityUi::PREVIEW_ROWS + 1), 10.0, 9.5);

		$this->assertDiffer(new CommunityUi()->getPreview($rows, TRUE, '2026-09-10'), $html, 'rien à résumer sous le plafond');

	}

	/**
	 * Les deux états sans tableau se distinguent, et le second dit la date plutôt qu'un message
	 * vide.
	 */
	public function testEmptyStatesUseTheComponent(): void {

		$aucun = new CommunityUi()->getPreview([], TRUE, '2026-09-10');
		$purge = new CommunityUi()->getPreview([], FALSE, '2026-08-01');

		$this->assertDiffer($aucun, $purge, 'les deux états ne disent pas la même chose');
		$this->assertTrue(str_contains($purge, '01/08/2026'), 'la date est écrite, pas le gabarit');

	}

}
?>
