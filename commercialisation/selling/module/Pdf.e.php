<?php
namespace selling;

class Pdf extends PdfElement {

	public function canRead(): bool {
		return $this['structure']->canSelling();
	}

	public function acceptSend(): bool {

		$this->expects(['type', 'emailedAt', 'createdAt']);

		return match($this['type']) {

			Pdf::DELIVERY_NOTE, Pdf::ORDER_FORM => (
				$this['emailedAt'] === NULL and
				in_array(substr($this['createdAt'], 0, 10), [\Clock::date(), date('Y-m-d', \Clock::shift('today - 1 day'))])
			),
			default => FALSE

		};

	}

	public function canDelete(): bool {
		return $this['structure']->canManage();
	}

}
?>
