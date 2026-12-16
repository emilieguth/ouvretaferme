<?php
namespace security;

/**
 * Les événements du journal d'accès Nginx sur l'écran « Accès » de l'administration : la recherche
 * et le tableau. Aucun geste : un bannissement du produit n'agit qu'à la connexion et à
 * l'inscription, il ne bloquerait rien devant Nginx.
 */
class AccessEventUi {

	public function __construct() {
		\Asset::css('security', 'access.css');
	}

	public function getSearch(\Search $search, ?int $nAccessEvent): string {

		$form = new \util\FormUi();

		$h = $form->openAjax('/security/admin/access', ['method' => 'get', 'class' => 'util-search']);
			$h .= $form->searchField($form->select('type', self::p('type')->values, $search->get('type'), ['placeholder' => s("Tous les événements")]));
			$h .= $form->searchField($form->text('ip', $search->get('ip'), ['placeholder' => s("Adresse")]));
			$h .= $form->searchField($form->text('host', $search->get('host'), ['placeholder' => s("Hôte")]));
			$h .= $form->searchField($form->date('from', $search->get('from')));
			$h .= $form->searchField($form->date('to', $search->get('to')));
			$h .= $form->searchSubmit('/security/admin/access', $search->get('type') or $search->get('ip') or $search->get('host') or $search->get('from') or $search->get('to'), $nAccessEvent);
		$h .= $form->close();

		return $h;

	}

	public function getCollection(\Collection $cAccessEvent, bool $configured): string {

		if($configured === FALSE) {
			return '<div class="util-empty">'.s("Les événements ne sont pas relevés sur cette installation.").'</div>';
		}

		if($cAccessEvent->empty()) {
			return '<div class="util-empty">'.s("Aucun événement sur la période.").'</div>';
		}

		$h = '<div class="util-overflow-sm">';
			$h .= '<table class="tr-even tr-hover">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Heure").'</th>';
						$h .= '<th>'.s("Événement").'</th>';
						$h .= '<th>'.s("Adresse").'</th>';
						$h .= '<th>'.s("Hôte").'</th>';
						$h .= '<th>'.$this->getStatusLegend().'</th>';
						$h .= '<th>'.s("Chemin").'</th>';
						$h .= '<th class="text-end">'.s("Réponses").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';

				foreach($cAccessEvent as $eAccessEvent) {

					$h .= '<tr>';
						$h .= '<td>'.$this->getHour($eAccessEvent).'</td>';
						$h .= '<td>'.$this->getType($eAccessEvent).'</td>';
						$h .= '<td>'.encode($eAccessEvent['ip']).'</td>';
						$h .= '<td>'.$this->getHost($eAccessEvent).'</td>';
						$h .= '<td>'.$this->getStatusIcon($eAccessEvent).'</td>';
						$h .= '<td class="security-access-path">'.$this->getPath($eAccessEvent).'</td>';
						$h .= '<td class="text-end">'.s("{count} en {status}", ['count' => $eAccessEvent['count'], 'status' => $eAccessEvent['status']]).'</td>';
					$h .= '</tr>';

				}

				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getHour(AccessEvent $eAccessEvent): string {

		$start = strtotime($eAccessEvent['hour']);

		return s("{date} de {from} à {to}", [
			'date' => \util\DateUi::numeric($eAccessEvent['hour'], \util\DateUi::DATE),
			'from' => date('H:i', $start),
			'to' => date('H:i', $start + 3600),
		]);

	}

	protected function getType(AccessEvent $eAccessEvent): string {

		$class = match($eAccessEvent['type']) {
			AccessEvent::SCAN, AccessEvent::GREY, AccessEvent::SPREAD => 'badge-neutral',
			AccessEvent::FLOOD, AccessEvent::SENSITIVE, AccessEvent::API => 'badge-warning',
			AccessEvent::ERROR, AccessEvent::INJECTION, AccessEvent::SCANNER => 'badge-danger',
		};

		return '<span class="badge '.$class.'">'.self::p('type')->values[$eAccessEvent['type']].'</span>';

	}

	protected function getHost(AccessEvent $eAccessEvent): string {

		$h = encode($eAccessEvent['host']);

		if($eAccessEvent['hosts'] !== NULL and $eAccessEvent['hosts'] > 1) {
			$h .= '<div class="util-annotation">'.p("et {value} autre hôte", "et {value} autres hôtes", $eAccessEvent['hosts'] - 1).'</div>';
		}

		return $h;

	}

	/**
	 * 444 est le refus de Nginx avant PHP (`framework/dev/conf/rewrite/scan.cfg`), 429 celui de sa
	 * limite de débit, dont l'algorithme est un seau qui déborde. 499, le client parti avant la
	 * réponse, ne dit rien du serveur et n'a pas de picto.
	 */
	protected function getStatusIcon(AccessEvent $eAccessEvent): string {

		$status = $eAccessEvent['status'];

		if($status === 444) {
			$icon = 'shield-fill-check';
		} else if($status === 429) {
			$icon = 'bucket-fill';
		} else if($status === 400) {
			$icon = 'x-octagon';
		} else if($status === 404 or $status === 410) {
			$icon = 'question-circle';
		} else if($status >= 500) {
			$icon = 'server';
		} else {
			return '';
		}

		return \Asset::icon($icon);

	}

	/**
	 * Le menu s'ouvre sur une autre icône que le point d'interrogation, qui est déjà le picto des 404.
	 */
	protected function getStatusLegend(): string {

		$h = '<a data-dropdown="bottom-start">'.\Asset::icon('info-circle').'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.s("Réponses du serveur").'</div>';
			$h .= '<div class="dropdown-text">'.\Asset::icon('shield-fill-check').'  '.s("Refusée par Nginx avant PHP (444)").'</div>';
			$h .= '<div class="dropdown-text">'.\Asset::icon('bucket-fill').'  '.s("Limite de débit dépassée (429)").'</div>';
			$h .= '<div class="dropdown-text">'.\Asset::icon('x-octagon').'  '.s("Requête invalide (400)").'</div>';
			$h .= '<div class="dropdown-text">'.\Asset::icon('question-circle').'  '.s("Page introuvable (404 et 410)").'</div>';
			$h .= '<div class="dropdown-text">'.\Asset::icon('server').'  '.s("Erreur du serveur (500 et plus)").'</div>';
			$h .= '<div class="dropdown-text dropdown-info">'.s("Une réponse 499, quand le client part avant la réponse, n'a pas de picto.").'</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getPath(AccessEvent $eAccessEvent): string {

		$h = encode($eAccessEvent['path']);

		$h .= match($eAccessEvent['type']) {
			AccessEvent::SCAN, AccessEvent::GREY => '<div class="util-annotation">'.p("{value} chemin distinct", "{value} chemins distincts", $eAccessEvent['paths']).'</div>',
			AccessEvent::FLOOD => '<div class="util-annotation">'.s("dernier chemin refusé").'</div>',
			AccessEvent::INJECTION => '<div class="util-annotation">'.p("{value} réponse en 2xx", "{value} réponses en 2xx", $eAccessEvent['successes']).'</div>',
			AccessEvent::SPREAD => '<div class="util-annotation">'.p("{value} adresse distincte", "{value} adresses distinctes", $eAccessEvent['ips']).'</div>',
			AccessEvent::SCANNER => '<div class="util-annotation">'.encode($eAccessEvent['tool']).'</div>',
			AccessEvent::API => ($eAccessEvent['paths'] === NULL) ? '' : '<div class="util-annotation">'.p("{value} identifiant parcouru", "{value} identifiants parcourus", $eAccessEvent['paths']).'</div>',
			AccessEvent::ERROR, AccessEvent::SENSITIVE => '',
		};

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = AccessEvent::model()->describer($property, [
			'type' => s("Événement"),
			'ip' => s("Adresse"),
			'host' => s("Hôte"),
			'path' => s("Chemin"),
			'status' => s("Statut"),
			'hour' => s("Heure"),
			'count' => s("Réponses"),
			'hosts' => s("Hôtes distincts"),
			'paths' => s("Chemins distincts"),
			'refused' => s("Refusées par Nginx"),
			'ips' => s("Adresses distinctes"),
			'successes' => s("Réponses en 2xx"),
			'tool' => s("Outil"),
		]);

		switch($property) {

			case 'type' :
				$d->values = [
					AccessEvent::SCAN => s("Balayage"),
					AccessEvent::FLOOD => s("Rafale"),
					AccessEvent::ERROR => s("Route en erreur"),
					AccessEvent::GREY => s("Zone grise"),
					AccessEvent::INJECTION => s("Injection"),
					AccessEvent::SENSITIVE => s("Route sensible"),
					AccessEvent::SPREAD => s("Chemin balayé"),
					AccessEvent::SCANNER => s("Outil d'attaque"),
					AccessEvent::API => s("Requêtage de l'API"),
				];
				break;

		}

		return $d;

	}

}
?>
