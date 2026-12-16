<?php
namespace user;

class RemoteLoginUi {

	/**
	 * Le formulaire qui porte ces champs à `$url`, sur une autre instance, et part dès qu'il est posé dans la page :
	 * la personne n'a rien à y lire. Un envoi natif, d'une page à l'autre, pour que le navigateur y joigne
	 * l'origine que l'instance d'arrivée juge (`RemoteLoginLib::acceptOrigin()`) et suive la redirection qu'elle
	 * répond.
	 *
	 * @param array<string, string> $fields À plat, un nom de champ par valeur, comme `RemoteLoginLib::sign()` les rend
	 */
	public function getForm(string $url, array $fields): string {

		$form = new \util\FormUi();

		$h = $form->openUrl($url, ['method' => 'post', 'onrender' => 'this.submit()']);
			$h .= $form->hiddens($fields);
		$h .= $form->close();

		return $h;

	}

}
?>
