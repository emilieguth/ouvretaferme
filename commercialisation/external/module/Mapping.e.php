<?php
namespace external;

class Mapping extends MappingElement {

	public function canRead(): bool {

		return \structure\Structure::getConnected()->canSelling();

	}

	// Les correspondances se modifient comme la configuration de la caisse (R-36).
	public function canWrite(): bool {

		return \structure\Structure::getConnected()->canManage();

	}

}
?>
