<?php
namespace design;

/**
 * La carte de component.css en texte brut, lue par un agent sans navigateur (`design/socle`). Les lignes
 * sont celles de la première et de la dernière déclaration d'une règle, pas celles de son sélecteur ni de
 * son accolade : le lecteur de feuilles du cadriciel ne rend pas la ligne d'un sélecteur.
 */
class SocleUi {

	/**
	 * Une ligne par famille de `SocleLib::MAP_RULES` règles ou plus, dans l'ordre de la feuille.
	 */
	public function getMap(array $rules, array $families): string {

		$h = s("Carte de {file}, une famille par conteneur, dans l'ordre de la feuille", ['file' => SocleLib::FILE])."\n";
		$h .= s("famille, règles, blocs, ligne de la première déclaration, ligne de la dernière")."\n\n";

		$shown = 0;
		$blocksShown = 0;

		foreach($families as $family => $blocks) {

			$positions = array_merge(...$blocks);

			if(count($positions) < SocleLib::MAP_RULES) {
				continue;
			}

			$shown++;
			$blocksShown += count($blocks);

			$h .= implode("\t", [
				$family,
				count($positions),
				count($blocks),
				$rules[$positions[0]]['line'],
				$rules[end($positions)]['end'],
			])."\n";

		}

		$h .= "\n".s("{shown} familles de {rules} règles ou plus en {blocks} blocs ; en tout {families} familles, {blocksAll} blocs, {rulesAll} règles", [
			'shown' => $shown,
			'rules' => SocleLib::MAP_RULES,
			'blocks' => $blocksShown,
			'families' => count($families),
			'blocksAll' => array_sum(array_map(count(...), $families)),
			'rulesAll' => count($rules),
		])."\n";

		return $h;

	}

	/**
	 * Chaque bloc d'une famille avec ses lignes, puis ses règles, leur sélecteur et leur `@media`.
	 */
	public function getFamily(array $rules, string $family, array $blocks): string {

		$h = p("Famille {family}, {value} bloc", "Famille {family}, {value} blocs", count($blocks), ['family' => $family])."\n";

		foreach($blocks as $block) {

			$h .= "\n".$this->getBlock($rules, $block)."\n";

			foreach($block as $position) {

				$rule = $rules[$position];

				$h .= '  '.$rule['line']."\t".implode(', ', $rule['selectors']);

				if($rule['media'] !== '') {
					$h .= "\t".$rule['media'];
				}

				$h .= "\n";

			}

		}

		return $h;

	}

	/**
	 * Chaque fragment, le bloc principal qu'il rejoindrait et les paires strictes qu'il franchirait.
	 */
	public function getFragments(array $rules, string $family, array $fragments): string {

		if($fragments === []) {
			return s("Famille {family} en un seul bloc", ['family' => $family])."\n";
		}

		$h = s("Famille {family}, bloc principal {block}", ['family' => $family, 'block' => $this->getBlock($rules, $fragments[0]['main'])])."\n";

		foreach($fragments as $fragment) {

			$h .= "\n".p("Fragment {block}, {value} paire stricte", "Fragment {block}, {value} paires strictes", count($fragment['pairs']), ['block' => $this->getBlock($rules, $fragment['block'])])."\n";

			foreach($fragment['pairs'] as [$position, $selector, $other, $otherSelector]) {
				$h .= '  '.$rules[$position]['line'].' '.$selector."\t".$rules[$other]['line'].' '.$otherSelector."\n";
			}

		}

		return $h;

	}

	private function getBlock(array $rules, array $block): string {
		return p("déclarations des lignes {first} à {last}, {value} règle", "déclarations des lignes {first} à {last}, {value} règles", count($block), [
			'first' => $rules[$block[0]]['line'],
			'last' => $rules[end($block)]['end'],
		]);
	}

}
?>
