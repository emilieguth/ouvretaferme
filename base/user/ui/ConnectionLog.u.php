<?php
namespace user;

/**
 * L'écran « Connexions admin » de l'administration : les filtres et le tableau des connexions des
 * administrateurs.
 */
class ConnectionLogUi {

	public function getSearch(\Search $search, int $nLog, \Collection $cUserAdmin): string {

		$form = new \util\FormUi();

		$users = [];

		foreach($cUserAdmin as $eUser) {
			$users[$eUser['id']] = $eUser->getName();
		}

		$h = $form->openAjax('/user/admin/connection', ['method' => 'get', 'class' => 'util-search']);
			$h .= $form->searchField($form->select('user', $users, $search->get('user'), ['placeholder' => s("Tous les administrateurs")]));
			$h .= $form->searchField($form->select('action', [
				ConnectionLogLib::FILTER_PASSWORD => s("Mot de passe"),
				ConnectionLogLib::FILTER_AUTO => s("Reconnexion automatique"),
				ConnectionLogLib::FILTER_UNKNOWN => s("Reconnexion depuis une adresse inconnue"),
				ConnectionLogLib::FILTER_EXTERNAL => s("En tant qu'un autre compte"),
			], $search->get('action'), ['placeholder' => s("Toutes les connexions")]));
			$h .= $form->searchField($form->text('ip', $search->get('ip'), ['placeholder' => s("Adresse")]));
			$h .= $form->searchField($form->date('from', $search->get('from')));
			$h .= $form->searchField($form->date('to', $search->get('to')));
			$h .= $form->searchSubmit('/user/admin/connection', $search->notEmpty(), $nLog);
		$h .= $form->close();

		return $h;

	}

	public function getCollection(\Collection $cLog): string {

		if($cLog->empty()) {
			return '<div class="util-empty">'.s("Aucune connexion à afficher.").'</div>';
		}

		$h = '<div class="util-overflow-xs">';
			$h .= '<table class="tr-even tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Quand").'</th>';
						$h .= '<th>'.s("Administrateur").'</th>';
						$h .= '<th>'.s("Connexion").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Appareil").'</th>';
						$h .= '<th>'.s("Adresse").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

				foreach($cLog as $eLog) {

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eLog['createdAt']).'</td>';
						$h .= '<td>'.$this->getUser($eLog['eUserAdministrator']).'</td>';
						$h .= '<td>'.$this->getConnection($eLog).'</td>';
						$h .= '<td class="hide-sm-down">'.self::p('device')->values[$eLog['device']].'</td>';
						$h .= '<td>'.encode($eLog['ip']).'</td>';
					$h .= '</tr>';

				}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	public function getHeader(User $eUser, int $nLog): string {

		$h = \main\DesignUi::getTitle('h3', encode($eUser->getName()).' '.\main\DesignUi::getCounter(\util\TextUi::number($nLog)));

		if($eUser['email'] !== NULL) {
			$h .= '<p>'.encode($eUser['email']).'</p>';
		}

		return $h;

	}

	public function getCollectionByUser(User $eUser, \Collection $cLog): string {

		if($cLog->empty()) {
			return '<div class="util-empty">'.s("Aucune connexion à afficher.").'</div>';
		}

		$h = '<div class="util-overflow-xs">';
			$h .= '<table class="tr-even tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Quand").'</th>';
						$h .= '<th>'.s("Action").'</th>';
						$h .= '<th>'.s("Appareil").'</th>';
						$h .= '<th>'.s("Adresse").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

				foreach($cLog as $eLog) {

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eLog['createdAt']).'</td>';
						$h .= '<td>'.$this->getActionByUser($eUser, $eLog).'</td>';
						$h .= '<td>'.$this->getDevice($eLog).'</td>';
						$h .= '<td><a href="/user/admin/?ip='.encode($eLog['ip']).'">'.encode($eLog['ip']).'</a></td>';
					$h .= '</tr>';

				}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne `LOGIN_EXTERNAL` porte le compte emprunté dans `user` et l'administrateur dans
	 * `userAction` : elle se lit depuis l'un ou depuis l'autre selon le compte affiché.
	 */
	protected function getActionByUser(User $eUser, Log $eLog): string {

		if($eLog['action'] === Log::LOGIN_EXTERNAL) {

			if($eLog['userAction']->is($eUser)) {
				return s("En tant que {value}", $this->getUser($eLog['user']));
			} else {
				return s("Par {value}, en tant que ce compte", $this->getUser($eLog['userAction']));
			}

		}

		$h = self::p('action')->values[$eLog['action']];

		if($eLog['unknownAddress']) {
			$h .= ' <span class="badge badge-warning">'.s("Adresse jamais vue en {value} jours", ConnectionLogLib::KNOWN_ADDRESS_IN_DAYS).'</span>';
		}

		return $h;

	}

	protected function getDevice(Log $eLog): string {

		$h = self::p('device')->values[$eLog['device']];

		if($eLog['deviceVersion'] !== NULL) {
			$h .= ' <span class="color-muted">'.s("version {value}", $eLog['deviceVersion']).'</span>';
		}

		return $h;

	}

	protected function getUser(User $eUser): string {

		return '<a href="/user/admin/?id='.$eUser['id'].'">'.encode($eUser->getName()).'</a>';

	}

	protected function getConnection(Log $eLog): string {

		if($eLog['action'] === Log::LOGIN_EXTERNAL) {
			return s("En tant que {value}", $this->getUser($eLog['eUserBorrowed']));
		}

		$h = self::p('action')->values[$eLog['action']];

		if($eLog['unknownAddress']) {
			$h .= ' <span class="badge badge-warning">'.s("Adresse jamais vue en {value} jours", ConnectionLogLib::KNOWN_ADDRESS_IN_DAYS).'</span>';
		}

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Log::model()->describer($property, [
			'action' => s("Connexion"),
			'device' => s("Appareil"),
		]);

		switch($property) {

			case 'action' :
				$d->values = [
					Log::LOGIN => s("Mot de passe"),
					Log::LOGIN_AUTO => s("Reconnexion automatique"),
					Log::LOGIN_EXTERNAL => s("En tant qu'un autre compte"),
					Log::LOGOUT => s("Déconnexion"),
				];
				break;

			case 'device' :
				$d->values = [
					Log::WEB => s("Ordinateur"),
					Log::APP => s("Application"),
					Log::MOBILE_WEB => s("Mobile"),
					Log::TABLET_WEB => s("Tablette"),
					Log::CRAWLER => s("Robot"),
				];
				break;

		}

		return $d;

	}

}
?>
