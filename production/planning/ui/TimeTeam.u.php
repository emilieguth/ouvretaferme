<?php
namespace planning;

/**
 * Le bloc du temps d'une équipe (`TimeTeamLib`), dans le formulaire d'un autre écran : une case du temps par
 * personne, nommée par elle et suivie de ses durées toutes faites, comme le temps des personnes d'une saisie de
 * récolte (`DurationUi::getStepInline()`, décidé le 2026-12-10). Rien ne part avant l'envoi du formulaire :
 * `PlanningTimeTeam` reporte chaque durée dans son champ caché `time[<user>]`.
 */
class TimeTeamUi {

	public function __construct() {

		\Asset::css('planning', 'planning.css');
		\Asset::js('planning', 'planning.js');

	}

	/**
	 * `$cUser` : les personnes dont on peut écrire le temps (`TimeTeamLib::getUsers()`), vide quand la
	 * structure ne suit pas le temps, et le bloc ne s'affiche pas.
	 *
	 * Avec une seule personne, la case n'a pas de nom : il ne dirait rien que le compte connecté ne sache déjà.
	 * Le temps est facultatif : une durée laissée à zéro n'est pas postée, et une personne sans durée n'a pas
	 * travaillé.
	 */
	public function getField(\util\FormUi $form, \Collection $cUser): string {

		if($cUser->empty()) {
			return '';
		}

		// Seule, la personne n'a pas de place à elle : ses refus tombent sur le bloc.
		$single = ($cUser->count() === 1);

		$h = '<div class="planning-time-crew" data-wrapper="timeTeam'.($single ? ' time['.$cUser->first()['id'].']' : '').'">';

			foreach($cUser as $eUser) {
				$h .= $this->getDuration($form, $eUser, $single);
			}

		$h .= '</div>';

		return $form->group(s("Temps de travail"), $h);

	}

	// Le refus de la durée d'une personne s'écrit sous ses durées ; seule, elle a celui du bloc.
	protected function getDuration(\util\FormUi $form, \user\User $eUser, bool $single): string {

		$h = '<div class="planning-time-crew-duration"'.($single ? '' : ' data-wrapper="time['.$eUser['id'].']"').'>';
			$h .= new DurationUi()->getStepInline('time-'.$eUser['id'], 0.0, eUser: $single ? new \user\User() : $eUser);
			$h .= $form->hidden('time['.$eUser['id'].']', '0', ['disabled' => TRUE]);
		$h .= '</div>';

		return $h;

	}

}
?>
