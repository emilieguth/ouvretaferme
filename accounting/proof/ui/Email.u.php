<?php
namespace proof;

class EmailUi {

	/**
	 * Le PDF fait du texte d'un e-mail sans pièce jointe (E-4). Son en-tête reprend ce que la fiche garde
	 * de l'e-mail (E-6), pour que le fichier se suffise hors de Ouvretaferme, dans une archive ou un export.
	 * Le HTML de l'expéditeur arrive privé de ce qui ferait quitter la page (`EmailLib::getPrintableHtml()`),
	 * et la page qui l'imprime lui interdit tout chargement venu d'ailleurs (`page/pdf/email.p.php`).
	 */
	public function getPdf(array $content): string {

		$h = '<dl class="util-presentation util-presentation-1 mb-2">';
			$h .= '<dt>'.s("Expéditeur").'</dt>';
			$h .= '<dd>'.encode($this->getSender($content['fromName'], $content['fromEmail'])).'</dd>';
			$h .= '<dt>'.s("Objet").'</dt>';
			$h .= '<dd>'.($content['subject'] === NULL ? '' : encode($content['subject'])).'</dd>';
			$h .= '<dt>'.s("Reçu le").'</dt>';
			$h .= '<dd>'.\util\DateUi::numeric($content['createdAt'], \util\DateUi::DATE_HOUR_MINUTE).'</dd>';
		$h .= '</dl>';

		if($content['html'] !== NULL) {
			$h .= '<div>'.$content['html'].'</div>';
		} else {
			$h .= '<div>'.\util\TextUi::multiline($content['text']).'</div>';
		}

		return $h;

	}

	/**
	 * Ce que la fiche garde de l'e-mail qui a apporté le justificatif (E-6), en rangées à la suite des
	 * siennes (`ProofUi::getPresentation()`). Sa date de réception est dans l'historique (`ProofUi::getReadHistory()`).
	 */
	public function getPresentation(Email $eEmail): string {

		$h = \main\DesignUi::getRecordItem(s("Expéditeur"), encode($this->getSender($eEmail['fromName'], $eEmail['fromEmail'])));

		if($eEmail['subject'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Objet"), encode($eEmail['subject']));
		}

		return $h;

	}

	public function getSender(?string $fromName, string $fromEmail): string {
		return ($fromName === NULL) ? $fromEmail : $fromName.' <'.$fromEmail.'>';
	}

}
?>
