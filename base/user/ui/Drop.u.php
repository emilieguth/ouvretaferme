<?php
namespace user;

/**
 * Handle user signup and profile edition
 */
class DropUi {

	/**
	 * La suppression du compte : ce qu'elle fait, puis le code envoyé par e-mail qui la confirme (`DropLib::requestClose()`).
	 * Pendant le délai, l'annulation, qui ne demande pas de code.
	 */
	public function close(User $eUser, MailCode $eMailCode): string {

		$eUser->expects(['email', 'deletedAt', 'cStructureOpen']);

		$h = '';

		if($eUser['deletedAt']) {

			$h .= \main\DesignUi::getCallout('danger', $this->getCloseMessage($eUser['deletedAt']));

			// Remis au planning pendant le délai, le compte en sortira à la clôture (`DropLib::closeExpired()`).
			if($eUser['cStructureOpen']->notEmpty()) {
				$h .= \main\DesignUi::getCallout('info', p("Ce jour-là, nous vous retirons aussi du planning de {list}.", "Ce jour-là, nous vous retirons aussi des plannings de {list}.", $eUser['cStructureOpen']->count(), ['list' => self::getStructures($eUser['cStructureOpen'])]));
			}

			$h .= '<a data-ajax="/user/close:doCancel" class="btn btn-primary">'.s("Annuler la suppression de mon compte").'</a>';

			return $h;

		}

		$consequences = [
			['icon' => 'box-arrow-right', 'text' => s("<b>Votre compte</b> sera désactivé au bout de {value} jours, et vous ne pourrez plus vous y connecter.", UserSetting::CLOSE_TIMEOUT)],
			['icon' => 'trash', 'text' => s("<b>Vos données</b> seront supprimées au bout de {value} jours.", UserSetting::CLOSE_TIMEOUT)]
		];

		if($eUser['cStructureOpen']->notEmpty()) {
			$consequences[] = ['icon' => 'calendar-x', 'text' => p("Dès la confirmation, nous vous retirons du planning de {list}, où votre temps de travail passé reste. Une annulation ne vous y remet pas.", "Dès la confirmation, nous vous retirons des plannings de {list}, où votre temps de travail passé reste. Une annulation ne vous y remet pas.", $eUser['cStructureOpen']->count(), ['list' => self::getStructures($eUser['cStructureOpen'])])];
		}

		$h .= \main\DesignUi::getWeigh(
			'danger',
			'person-x',
			s("Supprimer mon compte"),
			s("Vous disposez d'un délai de réflexion de {value} jours pour revenir sur votre décision.", UserSetting::CLOSE_TIMEOUT),
			$consequences,
			[s("Vous pouvez utiliser votre compte jusqu'à la fin du délai.")],
			TRUE
		);

		if($eMailCode->empty()) {
			$h .= $this->getSend($eUser);
		} else {
			$h .= $this->getForm($eUser);
		}

		return $h;

	}

	private function getSend(User $eUser): string {

		$h = '<p>'.s("Pour vérifier que c'est bien vous, nous envoyons un code à six chiffres à <b>{email}</b>. Il est valable dix minutes.", ['email' => encode($eUser['email'])]).'</p>';
		$h .= '<a data-ajax="/user/close:doSendCode" class="btn btn-danger">'.s("Recevoir le code").'</a>';

		return $h;

	}

	private function getForm(User $eUser): string {

		$form = new \util\FormUi();

		$h = '<p>'.s("Nous venons d'envoyer un code à <b>{email}</b>. Il est valable dix minutes et ne sert qu'une fois.", ['email' => encode($eUser['email'])]).'</p>';

		$h .= $form->openAjax('/user/close:doClose');

			$h .= $form->group(
				s("Code reçu"),
				$form->text('code', NULL, [
					'inputmode' => 'numeric',
					'autocomplete' => 'one-time-code',
					'placeholder' => str_repeat('0', ChallengeLib::CODE_LENGTH),
					'autofocus' => TRUE
				])
			);

			$h .= $form->group(content:
				$form->submit(s("Supprimer mon compte"), ['class' => 'btn btn-danger']).
				' <a data-ajax="/user/close:doSendCode" class="btn btn-outline-primary">'.s("Recevoir un nouveau code").'</a>'
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le retrait du planning qu'une structure a refusé à la demande de suppression (`DropLib::requestClose()`).
	 */
	public function getClosePlanning(\Collection $cStructure): string {

		return p("Nous n'avons pas pu vous retirer du planning de {list}. Votre compte n'est pas supprimé. Demandez un nouveau code pour réessayer.", "Nous n'avons pas pu vous retirer des plannings de {list}. Votre compte n'est pas supprimé. Demandez un nouveau code pour réessayer.", $cStructure->count(), ['list' => self::getStructures($cStructure)]);

	}

	/**
	 * « a », « a et b », « a, b et c ».
	 */
	protected static function getStructures(\Collection $cStructure): string {

		$names = $cStructure->makeArray(fn(\structure\Structure $eStructure) => '<b>'.encode($eStructure['name']).'</b>');
		$last = array_pop($names);

		return ($names === []) ? $last : implode(', ', $names).' '.s("et").' '.$last;

	}

	/**
	 * Returns a message when a user has closed is account
	 */
	public function getCloseMessage($deletedAt): string {

		return s("Vous avez choisi de fermer votre compte. Il sera définitivement clôturé le {date} et vous ne pourrez plus vous y connecter. Vous pouvez continuer à l'utiliser librement avant cette date.", ['date' => \util\DateUi::numeric($deletedAt, \util\DateUi::DATE)]);

	}

	/**
	 * Le message qui porte le code de suppression : sujet, corps texte, corps HTML. Le code s'écrit en deux groupes de
	 * trois chiffres, comme celui de la connexion (`ChallengeUi::formatCode()`).
	 */
	public static function getCodeMail(User $eUser, string $code): array {

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Vous avez demandé à supprimer votre compte. Saisissez ce code dans la fenêtre de suppression. Il est valable dix minutes et ne sert qu'une fois.").'</p>';

		return \main\MailSoftwareUi::format(
			s("Votre code pour supprimer votre compte"),
			$content,
			valueLabel: s("Votre code"),
			value: ChallengeUi::formatCode($code),
			asideTitle: s("Ce n'est pas vous ?"),
			asideText: s("Quelqu'un a accès à votre compte. Ignorez ce message, cette personne ne peut pas supprimer votre compte sans ce code, et changez votre mot de passe dès que possible."),
			brand: UserUi::getAccountBrand($eUser)
		);

	}

	public static function getCanceledMail(User $eUser): array {

		$brand = UserUi::getAccountBrand($eUser);

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Vous avez annulé la suppression de votre compte. Il reste ouvert, et vous pouvez continuer à l'utiliser.").'</p>';

		return \main\MailSoftwareUi::format(
			s("Annulation de la suppression de votre compte"),
			$content,
			asideTitle: s("Ce n'est pas vous ?"),
			asideText: s("Quelqu'un a accès à votre compte. Changez votre mot de passe dès que possible."),
			brand: $brand
		);

	}

}
?>
