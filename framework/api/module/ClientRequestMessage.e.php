<?php
namespace api;

/**
 * Un message du fil d'une demande d'accès, écrit par le demandeur ou par l'équipe. Le côté ne se poste
 * jamais : chaque action pose le sien, celle du demandeur dans `request.p.php`, celle de l'équipe dans
 * `admin/request.p.php`. Un message ne se modifie ni ne s'efface.
 */
class ClientRequestMessage extends ClientRequestMessageElement {

	#[\Override]
	public function canRead(): bool {

		$this->expects(['request']);

		return $this['request']->canRead();

	}

	/**
	 * `is()` tient deux éléments vides pour égaux : le compte connecté se demande sur place, sans compter
	 * sur la lecture de la demande faite avant.
	 */
	#[\Override]
	public function canCreate(): bool {

		$this->expects(['side', 'request' => ['user']]);

		$eUserOnline = \user\ConnectionLib::getOnline();

		return match($this['side']) {
			ClientRequestMessage::REQUESTER => (
				$eUserOnline->notEmpty() and
				$eUserOnline->isVerified() and
				$this['request']['user']->is($eUserOnline)
			),
			ClientRequestMessage::TEAM => \user\ConnectionLib::isSuper(),
		};

	}

	/**
	 * Les échanges se ferment à la décision, des deux côtés : l'accord ou le refus porte la dernière réponse.
	 */
	#[\Override]
	public function acceptCreate(): bool {

		$this->expects(['request' => ['status']]);

		return $this['request']['status'] === ClientRequest::WAITING;

	}

	#[\Override]
	public function canUpdate(): bool {
		return FALSE;
	}

	#[\Override]
	public function canDelete(): bool {
		return FALSE;
	}

}
?>
