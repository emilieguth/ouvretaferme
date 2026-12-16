<?php
namespace toolbox;

class CompositionWeek extends CompositionWeekElement {

	public function canRead(): bool {

		$this->expects(['formula']);

		return $this['formula']->canRead();

	}

	public function canWrite(): bool {

		$this->expects(['formula']);

		return $this['formula']->canWrite();

	}

	public function acceptWrite(): bool {

		$this->expects(['formula']);

		return $this['formula']->acceptWrite();

	}

	/**
	 * Le nombre d'espèces du panier sans prix cette semaine-là (`CompositionLib::getLineValue()`).
	 */
	public function countUnpriced(): int {

		$this->expects(['cCompositionLine']);

		return $this['cCompositionLine']->find(fn(CompositionLine $eCompositionLine) => $eCompositionLine['value'] === NULL)->count();

	}

}
?>
