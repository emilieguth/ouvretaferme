<?php
namespace loan;

/**
 * Le document de la banque en tête de la saisie d'un emprunt ou de son recalage, dans une zone util-drop :
 * l'appel tant que rien n'est déposé, puis la ligne du document et son état. Un document lu préremplit le
 * formulaire en dessous ; pendant la lecture, il n'y a pas de formulaire, le panneau se recharge à sa fin.
 * Un emprunt non vide désigne celui qu'on recale.
 */
class ReadingUi {

	public function __construct() {
		\Asset::css('loan', 'loan.css');
		\Asset::js('loan', 'loan.js');
	}

	public static function urlCreateLoan(Reading $eReading): string {

		$url = \structure\StructureUi::urlConnected('/loan/:create');

		return $eReading->empty() ? $url : $url.'&reading='.$eReading['id'];

	}

	/** Le formulaire d'où part le document : la saisie d'un emprunt, ou le recalage de `$eLoan`. */
	public static function urlForm(Reading $eReading, Loan $eLoan): string {
		return $eLoan->empty() ? self::urlCreateLoan($eReading) : RealignmentUi::urlCreate($eLoan, $eReading);
	}

	public static function urlDownload(Reading $eReading): string {
		return \structure\StructureUi::urlConnected('/loan/reading:pdf').'&id='.$eReading['id'];
	}

	/** Le document s'ouvre là où il vit : dans les justificatifs, ou dans le stockage des médias. */
	public static function urlDocument(Reading $eReading): string {

		$eReading->expects(['proof']);

		return $eReading['proof']->notEmpty() ? \proof\ProofUi::urlContent($eReading['proof']) : self::urlDownload($eReading);

	}

	/**
	 * Le nom sous lequel le document s'ouvre : celui du justificatif quand il y vit, qui peut être un justificatif
	 * déjà là sous un autre nom (`ReadingLib::storeProof()`), ou renommé depuis.
	 */
	public static function getDocumentName(Reading $eReading): string {

		$eReading->expects(['filename', 'proof']);

		return $eReading['proof']->notEmpty() ? \proof\ProofUi::getName($eReading['proof']) : $eReading['filename'];

	}

	/**
	 * La zone porte le refus d'un dépôt dans son champ `document`, après la ligne du document quand il y en
	 * a une : un nouveau dépôt depuis un document illisible se refuse sous lui.
	 *
	 * Avant tout dépôt, le champ entoure la case du téléphone et la zone, qui y est masquée : un refus tombe
	 * sous la case, seul geste visible à cette largeur, sans faire paraître une zone vide autour d'elle.
	 */
	public function getDeposit(\util\FormUi $form, Reading $eReading, bool $acceptProof, Loan $eLoan = new Loan(), bool $tosFeature = FALSE): string {

		if($eLoan->empty()) {
			$title = s("Partez du document de votre banque");
			$formats = s("Le tableau d'amortissement ou le contrat, en PDF");
		} else {
			$title = s("Partez du nouveau tableau de votre banque");
			$formats = s("Le tableau refait par la banque, en PDF");
		}

		$fileAttributes = [
			'accept' => '.pdf,application/pdf',
			'onchange' => 'LoanReading.choose(this)',
		];

		$h = '<div id="loan-reading" class="mb-2"';
			$h .= ' '.attr('data-deposit', \structure\StructureUi::urlConnected('/loan/reading:doCreate'));
			$h .= ' '.attr('data-size-max', (string)LoanSetting::DOCUMENT_SIZE_MAX);
			$h .= ' '.attr('data-too-big', AlertUi::getError('Reading::documentSize')('{size}'));
			if($eReading->notEmpty()) {
				$h .= ' '.attr('data-replace', (string)$eReading['id']);
			}
			if($eLoan->notEmpty()) {
				$h .= ' '.attr('data-loan', (string)$eLoan['id']);
			}
		$h .= '>';

			if($eReading->empty()) {

				$h .= '<div data-wrapper="document">';

					$tile = \Asset::icon('file-pdf');
					$tile .= '<div>'.$title.'</div>';
					$tile .= '<span>'.$formats.'</span>';
					$tile .= $form->file('document', ['class' => 'hide'] + $fileAttributes);

					$h .= \main\DesignUi::getTiles(\main\DesignUi::getTileLink('label', $tile), ['touch'], 'hide-md-up');

					$h .= \main\DropUi::open('LoanReading.drop(event, this)');
						$h .= \main\DropUi::getHead($title, $formats, s("Choisir le fichier"), $form, 'document', $fileAttributes, FALSE);
					$h .= '</div>';

				$h .= '</div>';

				if($tosFeature) {
					$h .= new \user\TosUi()->getFeature(\user\Tos::LOAN);
				}

			} else {

				$h .= \main\DropUi::open('LoanReading.drop(event, this)');
					$h .= \main\DropUi::getList($this->getRow($eReading));
					$h .= '<div data-wrapper="document">'.$form->file('document', ['class' => 'hide'] + $fileAttributes).'</div>';
				$h .= '</div>';

			}

		$h .= '</div>';

		if($eReading->notEmpty() and $this->isUnreadable($eReading)) {
			$h .= $this->getUnreadable($eReading, $acceptProof);
		}

		return $h;

	}

	protected function getRow(Reading $eReading): string {

		$h = '<div class="util-table-row">';
			$h .= '<div><div class="util-icon util-icon-round util-icon-accounting">'.\Asset::icon('file-pdf').'</div></div>';
			$h .= '<div class="util-drop-name">'.encode($eReading['filename']).'</div>';
			$h .= '<div class="util-drop-state">';
				if($eReading->isInterrupted()) {
					$h .= '<span class="color-danger">'.\Asset::icon('x-circle').' '.s("Interrompue").'</span>';
				} else if($eReading['status'] === Reading::UNREADABLE) {
					$h .= '<span class="color-danger">'.\Asset::icon('x-circle').' '.s("Illisible").'</span>';
				} else if($eReading->isRead()) {
					$h .= '<span class="color-success">'.\Asset::icon('check-lg').' '.s("Lu").'</span>';
				} else {
					$h .= '<span class="color-muted">'.\Asset::icon('hourglass-split').' '.s("Lecture en cours").'</span>';
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function isUnreadable(Reading $eReading): bool {
		return ($eReading['status'] === Reading::UNREADABLE or $eReading->isInterrupted());
	}

	/**
	 * Une lecture interrompue n'a rien jugé du document : sa phrase ne dit pas qu'il n'est pas un document
	 * de prêt. Le fichier reste avec l'emprunt ou le recalage saisi à la main, dans les justificatifs quand la
	 * structure les tient (`ReadingLib::storeProof()`).
	 */
	protected function getUnreadable(Reading $eReading, bool $acceptProof): string {

		$eReading->expects(['purpose', 'proof', 'hash']);

		$another = ['link' => '<a onclick="LoanReading.another()">'];

		$isRealign = ($eReading['purpose'] === Reading::REALIGN);

		// Une lecture partie d'un justificatif ne copie pas son document (`ReadingLib::depositFromProof()`) : elle
		// se relance depuis lui, et le document reste où il est
		$fromProof = ($eReading['proof']->notEmpty() and $eReading['hash'] === NULL);

		if($eReading->isInterrupted()) {

			$cause = s("La lecture s'est interrompue avant la fin.");

			if($fromProof) {
				$choice = s("Vous pouvez <link>relancer la lecture</link> ou saisir l'emprunt manuellement.", ['link' => '<a data-ajax="'.\structure\StructureUi::urlConnected('/loan/reading:doCreateFromProof').'" post-proof="'.$eReading['proof']['id'].'">']);
			} else if($isRealign) {
				$choice = s("Vous pouvez <link>envoyer de nouveau le fichier</link> ou recaler l'emprunt manuellement.", $another);
			} else {
				$choice = s("Vous pouvez <link>envoyer de nouveau le fichier</link> ou saisir l'emprunt manuellement.", $another);
			}

		} else if($isRealign) {
			$cause = s("Ce n'est pas un tableau d'amortissement lisible.");
			$choice = s("Vous pouvez <link>envoyer un autre fichier</link> ou recaler l'emprunt manuellement.", $another);
		} else {
			$cause = s("Ce n'est ni un tableau d'amortissement, ni un contrat lisible.");
			$choice = s("Vous pouvez <link>envoyer un autre fichier</link> ou saisir l'emprunt manuellement.", $another);
		}

		if($fromProof) {
			$kept = s("Le document reste dans vos justificatifs.");
		} else if($acceptProof) {
			$kept = s("Dans ce dernier cas, le fichier que vous avez envoyé sera tout de même stocké dans vos justificatifs, dans le dossier Emprunts.");
		} else if($isRealign) {
			$kept = s("Dans ce dernier cas, le fichier que vous avez envoyé sera tout de même gardé avec le recalage.");
		} else {
			$kept = s("Dans ce dernier cas, le fichier que vous avez envoyé sera tout de même gardé avec l'emprunt.");
		}

		$h = '<div class="util-block-danger mb-2">';
			$h .= '<h4>'.s("Le document n'a pas pu être lu").'</h4>';
			$h .= '<p>'.$cause.' '.$choice.' '.$kept.'</p>';
		$h .= '</div>';

		return $h;

	}

	/** La lecture en cours, relue toutes les 5 secondes (`LoanReading.watch()`). `$eLoan` est l'emprunt qu'on recale. */
	public function getProcessing(Reading $eReading, Loan $eLoan = new Loan()): string {

		$check = \structure\StructureUi::urlConnected('/loan/reading:check').'&id='.$eReading['id'];

		if($eLoan->notEmpty()) {
			$check .= '&loan='.$eLoan['id'];
		}

		if($eLoan->empty()) {
			$cancel = '<a data-ajax="'.\structure\StructureUi::urlConnected('/loan/reading:doCancel').'" post-id="'.$eReading['id'].'">'.s("Annuler la lecture et saisir manuellement").'</a>';
		} else {
			$cancel = '<a data-ajax="'.\structure\StructureUi::urlConnected('/loan/reading:doCancel').'" post-id="'.$eReading['id'].'" post-loan="'.$eLoan['id'].'">'.s("Annuler la lecture et recaler manuellement").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			\Asset::icon('hourglass-split', ['class' => 'util-animate-turn']).' '.s("Ouvretaferme lit actuellement votre document"),
			[
				s("Les informations extraites du document vous seront présentées pour confirmation à la fin de la lecture."),
				$cancel,
			],
			attributes: ['id' => 'loan-reading-processing', 'onrender' => 'LoanReading.watch(this, \''.$check.'\')']
		);

	}

	/**
	 * La lecture relue n'existe plus : annulée ou remplacée depuis un autre onglet, ou effacée par le
	 * nettoyage d'un dépôt. La relecture s'arrête avec le bloc qu'elle surveillait.
	 */
	public function getGone(Loan $eLoan = new Loan()): string {

		if($eLoan->empty()) {
			$link = '<a href="'.self::urlCreateLoan(new Reading()).'">'.s("Saisir l'emprunt manuellement").'</a>';
		} else {
			$link = '<a href="'.RealignmentUi::urlCreate($eLoan).'">'.s("Recaler l'emprunt manuellement").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(s("Ce document n'est plus disponible"), $link);

	}

	/** Le formulaire prérempli n'a reçu aucune saisie : l'échéance se demande une fois à son affichage. */
	public function getRead(): string {
		return '<div class="util-block-info mb-2" '.attr('onrender', 'LoanForm.calculate(this.closest(\'form\'))').'>'.s("Vérifiez chaque valeur extraite avant de créer l'emprunt.").'</div>';
	}

	/** Le recalage prérempli arrive calculé par la page : rien ne se redemande à son affichage. */
	public function getRealignRead(bool $isRateUnchanged): string {

		$h = s("Vérifiez chaque valeur extraite avant de confirmer.");

		if($isRateUnchanged) {
			$h .= ' '.s("Le taux n'a pas changé sur ce document et reste celui de l'emprunt.");
		}

		return '<div class="util-block-info mb-2">'.$h.'</div>';

	}

}
?>
