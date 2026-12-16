<?php
namespace learning;

/**
 * Une question du réseau qu'une de ses formations ne pose pas. Sans ligne, la formation pose toutes
 * les questions actives de son réseau : le cas courant ne s'écrit pas.
 */
class EnrollmentQuestionExclusion extends EnrollmentQuestionExclusionElement {

	/**
	 * Une exclusion se lit et s'écrit avec la question qu'elle écarte. `canWrite()` retombe ici.
	 */
	public function canRead(): bool {

		$this->expects(['question']);

		return $this['question']->canRead();

	}

}
?>
