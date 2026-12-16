<?php
new AdaptativeView('set', function($data, BaseTemplate $t) {

	$t->title = s("Réinitialiser mon mot de passe");
	$t->template .= ' presentation';

	echo new user\UserUi()->updatePassword(new \user\User(), $data->hash, $data->email);

	echo '<div class="util-signature-mascot">'.\Asset::svg('main', 'friends/oiseau.svg').'</div>';

});

new AdaptativeView('setFailed', function($data, BaseTemplate $t) {

	$t->title = s("Réinitialiser mon mot de passe");
	$t->template .= ' presentation';

	\Asset::css('user', 'user.css');

	echo '<div class="user-login-page">';

		echo '<p class="mb-2">'.s("Ce lien pour réinitialiser votre mot de passe a expiré ou alors vous avez déjà modifié votre mot de passe.").'</p>';

		echo '<div class="login-submit">';
			echo '<a href="/user/log:forgottenPassword" class="btn btn-primary">'.s("Renvoyer un lien").'</a>';
			echo '<div class="login-forgotten-password">';
				echo '<a href="/">'.s("Revenir sur la page d'accueil").'</a>';
			echo '</div>';
		echo '</div>';

	echo '</div>';

});
?>
