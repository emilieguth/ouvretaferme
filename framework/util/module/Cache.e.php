<?php
namespace util;

class Cache extends CacheElement {

	#[\Override]
	public function canRead(): bool {
		return TRUE;
	}

}
?>