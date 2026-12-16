<?php
namespace queue;

class Task extends TaskElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>