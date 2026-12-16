<?php
namespace mail;

class EmailUi {

	public function get(Email $e): \Panel {

		$status = match($e['status']) {
			Email::SENT => '<span class="badge badge-neutral badge-dot">'.s("Envoyé").'</span>',
			Email::WAITING, Email::SENDING => '<span class="badge badge-neutral badge-dot">'.s("En attente").'</span>',
			Email::DELIVERED, Email::OPENED, Email::ERROR_SPAM => '<span class="badge badge-success badge-dot">'.s("Reçu").'</span>',
			Email::ERROR_PROVIDER, Email::ERROR_BOUNCE, Email::ERROR_INVALID, Email::ERROR_BLOCKED => '<span class="badge badge-danger badge-dot">'.s("Bloqué").'</span>'
		};

		$items = \main\DesignUi::getRecordItem(s("Pour"), encode($e['to']));
		$items .= \main\DesignUi::getRecordItem(s("Titre"), encode($e['subject']));
		// Un e-mail qui n'est pas parti n'a pas de date d'envoi : sa date est celle de sa création
		if($e['sentAt'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Envoyé le"), \util\DateUi::numeric($e['sentAt']));
		} else {
			$items .= \main\DesignUi::getRecordItem(s("Créé le"), \util\DateUi::numeric($e['createdAt']));
		}

		$items .= \main\DesignUi::getRecordItem(s("État"), $status);

		if($e->isBlocked()) {
			$items .= \main\DesignUi::getRecordItem(s("Motif"), '<span class="color-danger-on-light">'.$this->getErrorDetail($e).'</span>');
		} else if($e['status'] === Email::ERROR_SPAM) {
			$items .= \main\DesignUi::getRecordItem(s("Signalement"), '<span class="color-danger-on-light">'.$this->getErrorDetail($e).'</span>');
		}

		$h = \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', fit: 'wide', class: 'mb-2');

		$h .= $e['html'];

		return new \Panel(
			id: 'panel-email-show',
			title: ($e['sentAt'] !== NULL) ? s("E-mail envoyé") : s("E-mail"),
			body: $h
		);

	}

	public function getList(\Collection $cEmail) {

		if($cEmail->empty()) {
			return '<div class="util-empty">'.s("Il n'y a aucun e-mail à afficher.").'</div>';
		}

		// Au téléphone, chaque e-mail est une carte : le titre sur la première rangée, puis l'envoi, l'état et la lecture
		// sous leur nom, à parts égales, les noms une fois en tête des cartes, et le motif d'un blocage ou le signalement
		// d'un e-mail indésirable sur sa propre rangée.
		$h = '<table class="util-table-stack util-list-cards util-table-stack-equal util-table-stack-equal-head">';

			$h .= '<thead>';
				// Au téléphone, les noms des valeurs de chaque carte, une fois au-dessus de toutes (util-table-stack-equal-head)
				$h .= '<tr class="util-table-stack-head util-table-stack-card-only">';
					$h .= '<th>'.s("Envoyé").'</th>';
					$h .= '<th>'.s("État").'</th>';
					$h .= '<th>'.s("Lu").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th>'.s("Titre").'</th>';
					$h .= '<th class="text-center">'.s("Envoyé").'</th>';
					$h .= '<th class="text-center">'.s("État").'</th>';
					$h .= '<th class="text-center">'.s("Lu").'</th>';
					$h .= '<th></th>';
					$h .= '<th></th>';
				$h .= '</tr>';
			$h .= '</thead>';
			$h .= '<tbody>';

			foreach($cEmail as $eEmail) {

				// Le rang s'ouvre entier sur l'e-mail par le chevron qui le clôt, à toutes les largeurs ; le titre garde son lien.
				$h .= '<tr class="util-table-row-open">';

					$h .= '<td>';
						$h .= '<a href="/mail/email?id='.$eEmail['id'].'" class="util-list-subject">'.encode($eEmail['subject']).'</a>';
						if($eEmail['hasAttachment']) {
							$h .= ' <span class="badge badge-primary">'.\Asset::icon('paperclip').'</span>';
						}
					$h .= '</td>';

					$h .= '<td class="text-center td-min-content" data-label="'.s("Envoyé").'">';
						if($eEmail['sentAt'] !== NULL) {
							$h .= \util\DateUi::numeric($eEmail['sentAt'], \util\DateUi::DATE_HOUR_MINUTE);
						} else {
							$h .= \util\TextUi::none();
						}
					$h .= '</td>';

					if($eEmail->isBlocked()) {

						$h .= '<td class="text-center color-danger-on-light" data-label="'.s("État").'"><b>'.s("BLOQUÉ").'</b></td>';
						$h .= '<td class="text-center" data-label="'.s("Lu").'">'.\Asset::icon('x-circle-fill', ['class' => 'asset-icon-lg']).'</td>';

						$h .= '<td class="color-danger-on-light util-table-stack-block">'.$this->getErrorDetail($eEmail).'</td>';

					} else {

						$h .= match($eEmail['status']) {
							Email::SENT => '<td class="text-center" data-label="'.s("État").'"><b>'.s("ENVOYÉ").'</b></td>',
							Email::WAITING, Email::SENDING => '<td class="text-center" data-label="'.s("État").'"><b>'.s("EN ATTENTE").'</b></td>',
							Email::DELIVERED, Email::OPENED, Email::ERROR_SPAM => '<td class="text-center color-success-on-light" data-label="'.s("État").'"><b>'.s("REÇU").'</b></td>'
						};

						if($eEmail['openedAt'] !== NULL) {
							$h .= '<td class="text-center color-success-on-light" data-label="'.s("Lu").'"><b>'.\Asset::icon('check-circle-fill', ['class' => 'asset-icon-lg']).'</b></td>';
						} else {
							$h .= '<td class="text-center" data-label="'.s("Lu").'"><b>'.\Asset::icon('question-circle-fill', ['class' => 'asset-icon-lg']).'</b></td>';
						}

						if($eEmail['status'] === Email::ERROR_SPAM) {
							$h .= '<td class="color-danger-on-light util-table-stack-block">'.$this->getErrorDetail($eEmail).'</td>';
						} else {
							$h .= '<td></td>';
						}

					}

					$h .= '<td class="td-min-content util-table-stack-action">';
						$h .= '<a href="/mail/email?id='.$eEmail['id'].'" class="util-link-cover">'.\Asset::icon('chevron-right').'</a>';
					$h .= '</td>';

				$h .= '</tr>';

			}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Ce qu'un statut ERROR_* dit de plus que l'état, pour la liste et pour la fiche : le motif d'un e-mail bloqué, ou le
	 * signalement d'un e-mail reçu. Ce n'est pas le libellé du statut, « Bloqué » ou « Reçu », d'où sa place hors du describer.
	 * L'écran d'une campagne le lit aussi : les textes n'ont qu'une source.
	 */
	public function getErrorDetail(Email $eEmail): string {

		return match($eEmail['status']) {
			Email::ERROR_PROVIDER => s("Le service d'envoi n'a pas accepté l'e-mail"),
			Email::ERROR_SPAM => s("Le destinataire a signalé l'e-mail comme indésirable"),
			Email::ERROR_BOUNCE => s("L'adresse e-mail n'est pas joignable"),
			Email::ERROR_INVALID => s("L'adresse e-mail n'est pas valide"),
			Email::ERROR_BLOCKED => s("Le service d'envoi a bloqué l'e-mail"),
		};

	}

}
?>
