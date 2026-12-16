<?php
namespace api;

/**
 * Un droit demandé, avec la raison que le demandeur en donne. Il reste tel que demandé : les droits
 * accordés sont ceux du client que l'accord crée (`ClientScope`).
 */
class ClientRequestScope extends ClientRequestScopeElement {

	#[\Override]
	public function canRead(): bool {
		return \user\ConnectionLib::isSuper();
	}

}
?>
