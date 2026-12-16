<?php
namespace api;

class ClientUi {

	public static function getScopeLabel(string $scopeName): string {

		$uiOauth = new OauthUi();

		return \Asset::icon($uiOauth->getDomainLabel(strtok($scopeName, ':'))[1]).' '.$uiOauth->getScopeTitle($scopeName).' <span class="util-literal">'.encode($scopeName).'</span> <span class="util-annotation">'.$uiOauth->getRenamed($scopeName).'</span>';

	}

	/**
	 * Ce que coûte de décocher un accès que des structures ont déjà donné. Toutes les lignes partent
	 * masquées, et `ApiClient.toggleWeigh()` montre celle d'un accès décoché.
	 */
	public function getWeighScopes(Client $eClient): string {

		$uiOauth = new OauthUi();
		$client = '<b>'.encode($eClient['name']).'</b>';

		$consequences = [];

		foreach($eClient['referencesByScope'] as $scopeName => $references) {

			$consequences[] = [
				'icon' => $uiOauth->getDomainLabel(strtok($scopeName, ':'))[1],
				'alert' => TRUE,
				'text' => p(
					"{value} structure a autorisé {client} avec {scope}. Son jeton en cours reste valable jusqu'à son expiration, au plus une heure. Ensuite {client} ne peut plus renouveler son accès et n'atteint plus cette structure tant qu'elle ne l'a pas autorisée de nouveau.",
					"{value} structures ont autorisé {client} avec {scope}. Le jeton en cours de chacune reste valable jusqu'à son expiration, au plus une heure. Ensuite {client} ne peut plus renouveler son accès et n'atteint plus ces structures tant que chacune ne l'a pas autorisée de nouveau.",
					$references,
					['client' => $client, 'scope' => $uiOauth->getScopeTitle($scopeName)]
				),
				'attributes' => ['class' => 'hide', 'data-scope' => $scopeName],
			];

		}

		return '<div class="hide" data-api-client-weigh>'.\main\DesignUi::getWeigh('warning', 'plug-fill', s("Ce que changent ces accès"), NULL, $consequences, [], NULL).'</div>';

	}

	/**
	 * Une application désactivée porte la pastille des demandes, comme une chose fermée ailleurs dans le produit.
	 */
	public static function getDisabledBadge(): string {
		return '<span class="badge badge-neutral badge-dot">'.s("Désactivée").'</span>';
	}

	public static function p(string $property): \PropertyDescriber {

		$d = Client::model()->describer($property, [
			'name' => s("Nom de l'application"),
			'redirectUris' => s("Adresses de retour"),
			'cScope' => s("Accès"),
		]);

		switch($property) {

			case 'name' :
				$d->labelAfter = \util\FormUi::info(s("Les structures le lisent sur l'écran où elles autorisent l'application"));
				break;

			case 'redirectUris' :
				$d->field = fn(\util\FormUi $form, Client $e) => $form->textarea('redirectUris', implode("\n", $e['redirectUris']), ['placeholder' => "https://\nhttp://localhost:3000/"]);
				$d->labelAfter = \util\FormUi::info(s("Une adresse par ligne"));
				break;

			case 'cScope' :
				$d->field = function(\util\FormUi $form, Client $e) {
					$names = $e['cScopeAvailable']->getColumn('name');
					return $form->checkboxes('cScope[]', array_combine($names, array_map(ClientUi::getScopeLabel(...), $names)), $e['cScope']->getColumn('name'), ['all' => FALSE]);
				};
				$d->labelAfter = fn(Client $e) => \util\FormUi::info('<a href="/api/admin/:scopes'.($e->exists() ? '?client='.$e['id'] : '').'">'.\Asset::icon('question-circle').' '.s("Détail des accès").'</a>');
				break;

		}

		return $d;

	}

}
?>
