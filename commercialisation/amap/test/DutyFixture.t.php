<?php
namespace amap;

/**
 * Le décor des permanences, partagé par les deux fichiers du lot F3 : `DutyRemindTest` (les deux
 * passes de nuit) et `VolunteerWithdrawalTest` (l'annonce d'un désistement).
 *
 * Il pose ce que les trois envois lisent et que le décor des distributions ne connaît pas : la
 * fonctionnalité allumée, les trois délais, des dates rapprochées d'aujourd'hui, des postes et des
 * adhérents joignables ou non.
 *
 * Aucune méthode de test ici : c'est un décor, comme `DistributionFixtureTest` dont il hérite.
 */
class DutyFixtureTest extends DistributionFixtureTest {

	/** L'AMAP prête à tenir des permanences, son bureau connecté : les écritures du décor pèsent un membre. */
	protected function amap(): \structure\Structure {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->features($eStructure, ['duties']);

		return $eStructure;

	}

	/** Les fonctionnalités de l'AMAP, posées sans repasser par l'interrupteur, que `FeatureTest` éprouve. */
	protected function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		// `ConfigurationLib::getByStructure()` mémoïse par structure : sans purge, les droits liraient la
		// liste d'avant.
		$this->forgetSeed();

	}

	/** Les deux délais d'envoi, posés hors formulaire : `DutyTest` éprouve le formulaire qui les écrit. */
	protected function delays(\structure\Structure $eStructure, ?int $remind, ?int $alert): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutyRemindDays'] = $remind;
		$eConfiguration['dutyAlertDays'] = $alert;

		ConfigurationLib::update($eConfiguration, ['dutyRemindDays', 'dutyAlertDays']);

	}

	/** Le délai d'inscription, qui décide seul si un désistement s'annonce. */
	protected function signupDays(\structure\Structure $eStructure, ?int $days): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutySignupDays'] = $days;

		ConfigurationLib::update($eConfiguration, ['dutySignupDays']);

		$this->forgetSeed();

	}

	/**
	 * La configuration telle que les envois la lisent.
	 *
	 * `ConfigurationLib::readByStructure()` ne charge de l'AMAP que son identifiant, quand les trois envois
	 * partent de la structure : ce décor relit donc la même sélection que le produit, faute de quoi il
	 * éprouverait une configuration que le produit n'emploie jamais.
	 */
	protected function configuration(\structure\Structure $eStructure): Configuration {

		return Configuration::model()
			->select(['amap' => \structure\StructureElement::getSelection(), 'features', 'dutySignupDays', 'dutyRemindDays', 'dutyAlertDays'])
			->whereAmap($eStructure)
			->get();

	}

	/**
	 * Une saison dont les premières dates sont rapprochées d'aujourd'hui, la plus proche en tête.
	 *
	 * Vingt-six semaines pour la même raison que `VolunteerTest` : `period()` part d'aujourd'hui + 30
	 * jours, et un décor de recette qui occupe les huit semaines par défaut ferait refuser la saison
	 * entière avant toute assertion.
	 *
	 * @param array<int> $days Les jours, comptés depuis aujourd'hui, où porter les premières dates.
	 * @return \Collection Les distributions de l'AMAP, relues, triées par date de livraison.
	 */
	protected function seasonNear(\structure\Structure $eStructure, array $days): \Collection {

		$cDistribution = $this->season($eStructure, 26);

		foreach($this->ranked($cDistribution) as $rank => $eDistribution) {

			if(isset($days[$rank]) === FALSE) {
				break;
			}

			$this->redate($eDistribution, $this->inDays($days[$rank]));

		}

		$cDistribution = DistributionLib::getByAmap($eStructure);

		// La saison semée peut déjà porter des postes venus du modèle de la configuration : ils
		// entreraient dans les fenêtres d'envoi sans que la méthode de test les ait voulus.
		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {

			foreach($cDuty as $eDuty) {
				DutyLib::delete($eDuty, refuseIfTaken: FALSE);
			}

		}

		return $cDistribution;

	}

	/**
	 * Les distributions par rang, la plus proche en tête.
	 *
	 * ⚠️ `iterator_to_array()` et non `Collection::getArrayCopy()`, qui descend dans chaque élément
	 * (`framework/core/Data.php`) et rend des tableaux là où le décor attend des `Distribution`.
	 *
	 * @return array<Distribution>
	 */
	protected function ranked(\Collection $cDistribution): array {
		return array_values(iterator_to_array($cDistribution));
	}

	/** Un poste sur une date, relu par le chemin de l'écran : les droits de l'inscription lisent sa distribution. */
	protected function duty(Distribution $eDistribution, string $name, int $places = 1): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => $name,
			'places' => $places
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	/** Un adhérent de l'AMAP, avec ou sans adresse. */
	protected function customer(\structure\Structure $eStructure, string $firstName, ?string $email): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// L'adresse se construit toujours, vide comprise : `email` est une colonne nullable, la chaîne
		// vide y devient NULL, et l'omettre de la liste laisserait la propriété non posée sur un élément
		// que `CustomerLib::create()` lit ensuite.
		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => 'zzTest F3',
			'email' => $email ?? '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhérent '.$firstName.' refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	protected function signupCustomer(Duty $eDuty, \selling\Customer $eCustomer): Volunteer {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

		return $eVolunteer;

	}

	protected function inDays(int $days): string {
		return date('Y-m-d', strtotime(\Clock::date().' '.($days < 0 ? '- '.abs($days) : '+ '.$days).' days'));
	}

}
?>
