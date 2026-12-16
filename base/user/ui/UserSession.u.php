<?php
namespace user;

/**
 * « Mes sessions » : les sessions ouvertes d'un compte puis ses appareils qui se reconnectent seuls, dans le panneau
 * de Mon compte pour son titulaire, et au-dessus de l'historique des connexions pour un administrateur. Les deux
 * listes et leurs gestes sont les mêmes ; seul l'administrateur voit l'adresse en lien vers les comptes qui l'ont
 * montrée, et ne voit aucune ligne marquée comme la sienne.
 */
class UserSessionUi {

	public function __construct() {
		\Asset::css('user', 'user.css');
	}

	public function getPanel(\Collection $cSession, \Collection $cUserAuto): \Panel {

		return new \Panel(
			id: 'panel-user-sessions',
			title: s("Mes sessions"),
			body: $this->getLists(new User(), $cSession, $cUserAuto)
		);

	}

	/**
	 * `$eUserAdmin` est le compte que l'administrateur regarde, vide sur Mon compte. `$canClose` vaut FALSE quand
	 * l'administrateur ne peut pas agir sur ce compte (`acceptAdminAccess()`) : les listes se lisent alors seules.
	 */
	public function getLists(User $eUserAdmin, \Collection $cSession, \Collection $cUserAuto, bool $canClose = TRUE): string {

		$h = \main\DesignUi::getTitle('h3', s("Sessions ouvertes").' '.\main\DesignUi::getCounter($cSession->count()), $canClose ? $this->getCloseEverywhere($eUserAdmin, $cSession, $cUserAuto) : '');
		$h .= $this->getSessions($eUserAdmin, $cSession, $canClose);

		$h .= \main\DesignUi::getTitle('h3', s("Appareils qui se reconnectent seuls").' '.\main\DesignUi::getCounter($cUserAuto->count()), class: 'mt-2');
		$h .= $this->getDevices($eUserAdmin, $cUserAuto, $canClose);

		return $h;

	}

	/**
	 * Le geste qui ferme tout, à droite du titre des sessions : sur Mon compte, sauf cette session et ce navigateur ;
	 * pour l'administrateur, tout le compte.
	 */
	protected function getCloseEverywhere(User $eUserAdmin, \Collection $cSession, \Collection $cUserAuto): string {

		if($eUserAdmin->notEmpty()) {

			if($cSession->empty() and $cUserAuto->empty()) {
				return '';
			}

			return '<div><a data-ajax="/user/admin/connection:doCloseAll" post-id="'.$eUserAdmin['id'].'" class="btn btn-outline-primary" data-confirm="'.s("Fermer toutes les sessions de {value} et oublier tous ses appareils ? Il devra se reconnecter avec son mot de passe.", $eUserAdmin->getName()).'">'.\Asset::icon('box-arrow-right').' '.s("Déconnecter {value} partout", $eUserAdmin->getName()).'</a></div>';

		}

		if(
			$cSession->find(fn($eSession) => $eSession['current'] === FALSE)->empty() and
			$cUserAuto->find(fn($eUserAuto) => $eUserAuto['current'] === FALSE)->empty()
		) {
			return '';
		}

		return '<div><a data-ajax="/user/settings:doCloseElsewhere" class="btn btn-outline-primary" data-confirm="'.s("Fermer toutes vos autres sessions et oublier tous vos autres appareils ? Vous restez connecté ici.").'">'.\Asset::icon('box-arrow-right').' '.s("Me déconnecter partout ailleurs").'</a></div>';

	}

	protected function getSessions(User $eUserAdmin, \Collection $cSession, bool $canClose): string {

		if($cSession->empty()) {
			return '<div class="util-empty">'.s("Aucune session ouverte.").'</div>';
		}

		$h = '<div class="util-table util-table-stack util-table-even util-list-cards user-session-list">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Appareil").'</div>';
				$h .= '<div>'.s("Lieu").'</div>';
				$h .= '<div>'.s("Ouverte le").'</div>';
				$h .= '<div>'.s("Dernière activité").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cSession as $eSession) {

				$eLog = $eSession['eLog'];
				$current = ($eSession['current'] and $eUserAdmin->empty());

				$h .= '<div class="util-table-row">';

					$h .= '<div>';
						$h .= $eLog->empty() ? s("Appareil inconnu") : $this->getDevice($eLog['device']);
						if($current) {
							$h .= '<div><span class="badge badge-settings">'.s("Cette session").'</span></div>';
						}
					$h .= '</div>';

					$h .= '<div data-label="'.s("Lieu").'">'.$this->getPlace($eUserAdmin, $eSession['eCountry'], $eLog->empty() ? NULL : $eLog['ip']).'</div>';

					$h .= '<div data-label="'.s("Ouverte le").'">';
						if($eLog->empty()) {
							$h .= s("Inconnu");
						} else {
							$h .= \util\DateUi::numeric($eLog['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);
							$h .= '<div class="util-annotation">'.ConnectionLogUi::p('action')->values[$eLog['action']].'</div>';
						}
					$h .= '</div>';

					$h .= '<div data-label="'.s("Dernière activité").'">'.($eSession['active'] ? s("En ce moment") : s("Vers {value}", \util\DateUi::numeric($eSession['updatedAt'], \util\DateUi::DATE_HOUR_MINUTE))).'</div>';

					$h .= '<div class="util-table-stack-action">';
						if($canClose and $current === FALSE) {
							$h .= \main\DesignUi::getGear($this->getCloseSession($eUserAdmin, $eSession));
						}
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getDevices(User $eUserAdmin, \Collection $cUserAuto, bool $canClose): string {

		if($cUserAuto->empty()) {
			return '<div class="util-empty">'.s("Aucun appareil ne se reconnecte seul.").'</div>';
		}

		$h = '<div class="util-table util-table-stack util-table-even util-list-cards user-session-list">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Appareil").'</div>';
				$h .= '<div>'.s("Lieu").'</div>';
				$h .= '<div>'.s("Depuis le").'</div>';
				$h .= '<div>'.s("Dernière reconnexion").'</div>';
				$h .= '<div></div>';
			$h .= '</div>';

			foreach($cUserAuto as $eUserAuto) {

				$current = ($eUserAuto['current'] and $eUserAdmin->empty());

				$h .= '<div class="util-table-row">';

					$h .= '<div>';
						$h .= ($eUserAuto['device'] === NULL) ? s("Appareil inconnu") : $this->getDevice($eUserAuto['device']);
						if($current) {
							$h .= '<div><span class="badge badge-settings">'.s("Ce navigateur").'</span></div>';
						}
					$h .= '</div>';

					$h .= '<div data-label="'.s("Lieu").'">'.$this->getPlace($eUserAdmin, $eUserAuto['eCountry'], $eUserAuto['ip']).'</div>';
					$h .= '<div data-label="'.s("Depuis le").'">'.($eUserAuto['createdAt'] === NULL ? s("Inconnu") : \util\DateUi::numeric($eUserAuto['createdAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</div>';
					$h .= '<div data-label="'.s("Dernière reconnexion").'">'.\util\DateUi::numeric($eUserAuto['usedAt'], \util\DateUi::DATE_HOUR_MINUTE).'</div>';

					$h .= '<div class="util-table-stack-action">';
						if($canClose and $current === FALSE) {
							$h .= \main\DesignUi::getGear($this->getForgetDevice($eUserAdmin, $eUserAuto));
						}
					$h .= '</div>';

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getCloseSession(User $eUserAdmin, \session\Session $eSession): string {

		$confirm = s("Fermer cette session ? Si l'appareil se reconnecte seul, il en ouvrira une autre tant qu'il n'est pas oublié dans la liste des appareils.");

		if($eUserAdmin->empty()) {
			$attributes = 'data-ajax="/user/settings:doCloseSession" post-handle="'.$eSession['handle'].'"';
		} else {
			$attributes = 'data-ajax="/user/admin/connection:doCloseSession" post-id="'.$eUserAdmin['id'].'" post-handle="'.$eSession['handle'].'"';
		}

		return '<a '.$attributes.' class="dropdown-item" data-confirm="'.$confirm.'">'.s("Fermer la session").'</a>';

	}

	protected function getForgetDevice(User $eUserAdmin, UserAuto $eUserAuto): string {

		$confirm = s("Oublier cet appareil ? Il ne se reconnectera plus seul, et sa session en cours reste ouverte tant qu'elle n'est pas fermée.");

		if($eUserAdmin->empty()) {
			$attributes = 'data-ajax="/user/settings:doForgetDevice" post-id="'.$eUserAuto['id'].'"';
		} else {
			$attributes = 'data-ajax="/user/admin/connection:doForgetDevice" post-id="'.$eUserAdmin['id'].'" post-device="'.$eUserAuto['id'].'"';
		}

		return '<a '.$attributes.' class="dropdown-item" data-confirm="'.$confirm.'">'.s("Oublier cet appareil").'</a>';

	}

	protected function getDevice(string $device): string {

		$icon = match($device) {
			Log::WEB => 'laptop',
			Log::APP => 'app',
			Log::MOBILE_WEB => 'phone',
			Log::TABLET_WEB => 'tablet',
			Log::CRAWLER => 'robot',
		};

		return \Asset::icon($icon).' '.ConnectionLogUi::p('device')->values[$device];

	}

	protected function getPlace(User $eUserAdmin, Country $eCountry, ?string $ip): string {

		if($ip === NULL) {
			return s("Inconnu");
		}

		$address = $eUserAdmin->empty() ? encode($ip) : '<a href="/user/admin/?ip='.encode($ip).'">'.encode($ip).'</a>';

		if($eCountry->empty()) {
			return $address;
		}

		return encode($eCountry['name']).'<div class="util-annotation">'.$address.'</div>';

	}

}
?>
