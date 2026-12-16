<?php
namespace external;

class SheetMapping extends SheetMappingElement {

	public function canRead(): bool {

		return \structure\Structure::getConnected()->canSelling();

	}

	// Le mode retenu s'écrit par qui importe la feuille
	public function canWrite(): bool {

		return \structure\Structure::getConnected()->canWriteSelling();

	}

}
?>
