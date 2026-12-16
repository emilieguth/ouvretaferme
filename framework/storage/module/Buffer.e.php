<?php
namespace storage;

class Buffer extends BufferElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>