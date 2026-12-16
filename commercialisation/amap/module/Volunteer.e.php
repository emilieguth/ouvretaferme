<?php
namespace amap;

class Volunteer extends VolunteerElement {

	/**
	 * Le poste voyage entier, avec sa distribution, son AMAP, son état et sa date, parce que les deux droits
	 * et l'état se lisent dessus. L'adhérent voyage avec son compte, que `Customer::canPublic()` compare
	 * au connecté, et avec son nom, que l'écran rend.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'duty' => Duty::getSelection(),
			'customer' => ['user', 'firstName', 'lastName', 'name', 'status']
		];

	}

	/**
	 * Une inscription se lit partout où se lit le poste qu'elle porte, donc par tout le collectif,
	 * référent compris, et par l'adhérent sur la sienne, qui n'entre pas dans le collectif.
	 */
	public function canRead(): bool {

		$this->expects(['duty', 'customer']);

		return (
			$this['duty']->canRead() or
			$this['customer']->canPublic()
		);

	}

	/**
	 * Le droit d'inscrire ou de désinscrire **quelqu'un** sur ce poste, la personne mise à part.
	 *
	 * Deux acteurs écrivent, et pas jusqu'au même jour : le bureau jusqu'à la distribution, l'adhérent
	 * jusqu'à `dutySignupDays` jours avant. C'est la définition d'un droit, et c'est pourquoi ces termes
	 * sont ici et non dans `acceptWrite()`, commun aux deux branches : `dutyMode` y refuserait l'écriture
	 * **du bureau** en mode `OFFICE`, et la fenêtre lui fermerait « Inscrire quelqu'un » à trois jours de
	 * la distribution, au moment où elle lui sert le plus.
	 */
	public function canSignup(): bool {

		$this->expects(['duty' => ['distribution' => ['amap', 'shopDate' => ['deliveryDate']]]]);

		$eStructureAmap = $this['duty']['distribution']['amap'];
		$eConfiguration = $eStructureAmap->conf(Configuration::class);

		return (
			$eStructureAmap->canManage() or
			(
				$eConfiguration['dutyMode'] === Configuration::FREE and
				$eConfiguration->isSignupOpen($this['duty']['distribution']['shopDate']['deliveryDate'])
			)
		);

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canCreate()` retombe sur `canWrite()`, qui pèse la personne inscrite,
	 * et une inscription neuve ne la porte pas encore, le POST ne l'apportant qu'à `build()`. Qui peut
	 * être inscrit est donc tranché par l'étape `registrable` de `properties()`, sur la liste que
	 * `VolunteerLib::prepareCreate()` a réduite à ce que l'acteur a le droit d'inscrire.
	 */
	public function canCreate(): bool {

		return $this->canSignup();

	}

	/**
	 * Le bureau écrit sur n'importe qui du collectif, l'adhérent sur sa seule ligne : l'utilisateur
	 * connecté **est** cette personne. Un adhérent ne désinscrit donc pas son voisin, même quand le
	 * collectif laisse chacun s'inscrire.
	 *
	 * `canDelete()` retombe ici : la fenêtre ferme « Me désinscrire » à l'adhérent et laisse
	 * « Désinscrire » au bureau, ce que l'écran dit littéralement (« Prévenez le bureau »).
	 */
	public function canWrite(): bool {

		$this->expects(['customer']);

		return (
			$this->canSignup() and
			(
				$this['duty']['distribution']['amap']->canManage() or
				$this['customer']->canPublic()
			)
		);

	}

	/**
	 * L'état d'une inscription **est** celui de son poste, terme pour terme : `hasFeature('duties')`, la
	 * distribution active, la date non passée. Le déléguer plutôt que le recopier laisse une seule règle
	 * à un seul endroit ; une recopie dériverait sans que rien ne le voie.
	 *
	 * Pas d'`acceptCreate()` qui coupe l'héritage, pour la même raison que `Duty` : une inscription
	 * neuve porte son poste dès `getCreateElement()`, chargé avec sa distribution.
	 */
	public function acceptWrite(): bool {

		$this->expects(['duty']);

		return $this['duty']->acceptWrite();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('customer')
			->addAfterCheck('duplicate', function(\selling\Customer $eCustomer): bool {

				$this->expects(['registered']);

				return in_array($eCustomer['id'], $this['registered'], TRUE) === FALSE;

			})
			// La seule borne inter-AMAP du module : `Customer::canPublic()` ne pèse que l'utilisateur
			// connecté et non la structure, donc rien dans `canWrite()` n'empêche de poster sa fiche de
			// l'AMAP B sur un poste de l'AMAP A.
			->addAfterCheck('registrable', function(\selling\Customer $eCustomer): bool {

				$this->expects(['cCustomerRegistrable']);

				return $this['cCustomerRegistrable']->offsetExists($eCustomer['id']);

			});

	}

}
?>
