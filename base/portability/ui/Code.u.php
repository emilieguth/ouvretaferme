<?php
namespace portability;

/**
 * Le panneau qui précède le téléchargement de l'archive : ce qu'elle contient, pourquoi y faire attention, ce que
 * nous conseillons, puis le code envoyé par e-mail qui ouvre le fichier (`\user\MailCodeLib`).
 */
class CodeUi {

	public function unlock(Request $eRequest, \user\MailCode $eMailCode, \user\User $eUser): \Panel {

		$eRequest->expects(['id', 'size', 'expiresAt']);
		$eUser->expects(['email']);

		$h = '<h4>'.s("Ce que contient l'archive").'</h4>';
		$h .= '<p>'.s("Toutes les données de votre structure dans Ouvretaferme, en SQL : vos produits et votre planning, vos clients avec leurs coordonnées, vos ventes et vos factures, votre comptabilité et vos opérations bancaires, les noms des membres de votre équipe, leurs absences et leur temps de travail.").'</p>';
		$h .= '<p>'.s("Elle ne contient ni les fichiers et photos que vous avez envoyés, ni l'adresse e-mail et le mot de passe des comptes de votre équipe.").'</p>';

		$h .= '<h4>'.s("Pourquoi y faire attention").'</h4>';
		$h .= '<p>'.s("Une grande partie de ces données désigne des personnes : vos clients, avec leur nom, leur adresse, leur téléphone et ce qu'ils vous ont acheté, et les membres de votre équipe. Le fichier n'est pas chiffré, et toute personne qui l'ouvre peut tout lire. Une fois le fichier téléchargé, votre compte ne le protège plus : sa sécurité dépend de l'endroit où vous le rangez.").'</p>';

		$h .= '<h4>'.s("Ce que nous vous conseillons").'</h4>';
		$h .= '<ul>';
			$h .= '<li>'.s("Rangez l'archive sur un ordinateur ou un disque auquel vous seul avez accès, jamais dans un dossier partagé.").'</li>';
			$h .= '<li>'.s("Si vous la gardez, chiffrez-la, par exemple sur un disque chiffré ou dans une archive protégée par un mot de passe.").'</li>';
			$h .= '<li>'.s("Ne l'envoyez pas par e-mail et ne la déposez pas sur un service de partage de fichiers.").'</li>';
			$h .= '<li>'.s("Effacez-la quand vous n'en avez plus besoin, sans oublier la corbeille.").'</li>';
			$h .= '<li>'.s("Ne chargez sur une installation de Ouvretaferme autohébergée qu'une archive téléchargée depuis votre propre compte, car elle contient des commandes SQL que la base exécute telles quelles.").'</li>';
		$h .= '</ul>';

		$h .= '<h4>'.s("Le code").'</h4>';

		if($eMailCode->empty()) {
			$h .= $this->getSend($eRequest, $eUser);
		} else {
			$h .= $this->getForm($eRequest, $eUser);
		}

		return new \Panel(
			id: 'panel-portability-unlock',
			title: s("Télécharger l'archive"),
			subTitle: s("{size}, jusqu'au {date}", ['size' => \util\TextUi::size($eRequest['size']), 'date' => \util\DateUi::numeric($eRequest['expiresAt'], \util\DateUi::DATE)]),
			body: $h,
		);

	}

	private function getSend(Request $eRequest, \user\User $eUser): string {

		$h = '<p>'.s("Pour vérifier que c'est bien vous, nous envoyons un code à six chiffres à <b>{email}</b>. Il est valable dix minutes et ne sert qu'une fois.", ['email' => encode($eUser['email'])]).'</p>';
		$h .= '<a data-ajax="/portability/request:doSendCode" post-id="'.$eRequest['id'].'" class="btn btn-primary">'.s("Recevoir le code").'</a>';

		return $h;

	}

	private function getForm(Request $eRequest, \user\User $eUser): string {

		$form = new \util\FormUi();

		$h = '<p>'.s("Nous venons d'envoyer un code à <b>{email}</b>. Il est valable dix minutes et ne sert qu'une fois.", ['email' => encode($eUser['email'])]).'</p>';

		$h .= $form->openAjax('/portability/request:doDownload', [
			'data-ajax-download' => ''
		]);

			$h .= $form->hidden('id', $eRequest);

			$h .= $form->group(
				s("Code reçu"),
				$form->text('code', NULL, [
					'inputmode' => 'numeric',
					'autocomplete' => 'one-time-code',
					'placeholder' => str_repeat('0', \user\ChallengeLib::CODE_LENGTH),
					'autofocus' => TRUE
				])
			);

			$h .= $form->group(content:
				$form->submit(s("Télécharger l'archive"), ['data-waiter' => s("Téléchargement en cours...")]).
				' <a data-ajax="/portability/request:doSendCode" post-id="'.$eRequest['id'].'" class="btn btn-outline-primary">'.s("Recevoir un nouveau code").'</a>'
			);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le message qui porte le code : sujet, corps texte, corps HTML. Le code s'écrit en deux groupes de trois
	 * chiffres, comme celui de la connexion (`\user\ChallengeUi::formatCode()`).
	 */
	public static function getMail(Request $eRequest, string $code): array {

		$eRequest->expects(['structure' => ['name']]);

		$content = '<p>'.s("Bonjour,").'</p>';
		$content .= '<p>'.s("Vous avez demandé à télécharger l'archive de la structure <b>{value}</b>. Saisissez ce code sur la page de téléchargement. Il est valable dix minutes et ne sert qu'une fois.", encode($eRequest['structure']['name'])).'</p>';

		return \main\MailSoftwareUi::format(
			s("Votre code pour télécharger l'archive"),
			$content,
			valueLabel: s("Votre code"),
			value: \user\ChallengeUi::formatCode($code),
			asideTitle: s("Ce n'est pas vous ?"),
			asideText: s("Quelqu'un a accès à votre compte. Ignorez ce message, cette personne ne peut pas télécharger l'archive sans ce code, et changez votre mot de passe dès que possible.")
		);

	}

}
?>
