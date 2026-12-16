<?php
namespace amap;

/**
 * Les panneaux de l'absence (G3) : la poser sur une date retenue, l'annuler sur une date
 * d'absence. Les deux fiches de la souscription, celle de l'adhérent et celle du producteur, les
 * ouvrent depuis le jeton de la date (`SubscriptionUi::getCommittedGrid()`), et la pose aussi depuis
 * le bouton au-dessus de la grille, qui demande d'abord la date manquée.
 */
class SubscriptionDistributionUi {

	/**
	 * `$side` est la fiche qui ouvre le panneau, `NULL` pour celle de l'adhérent : un panneau qu'un
	 * geste a fermé y ramène (`subscriptionDistribution.p.php`).
	 */
	public static function urlAbsent(SubscriptionDistribution $eSubscriptionDistribution, ?string $side = NULL): string {
		return '/amap/subscriptionDistribution:absent?id='.$eSubscriptionDistribution['id'].self::getOrigin($side);
	}

	public static function urlAbsentNew(Subscription $eSubscription, ?string $side = NULL): string {
		return '/amap/subscriptionDistribution:absentNew?id='.$eSubscription['id'].self::getOrigin($side);
	}

	public static function urlKeep(SubscriptionDistribution $eSubscriptionDistribution, ?string $side = NULL): string {
		return '/amap/subscriptionDistribution:keep?id='.$eSubscriptionDistribution['id'].self::getOrigin($side);
	}

	protected static function getOrigin(?string $side): string {
		return ($side === NULL) ? '' : '&origin='.$side;
	}

	/**
	 * Ce qui a sorti la date de la souscription, pour le badge de sa ligne chez l'adhérent, sur sa
	 * fiche et dans son document : la vente que le producteur a annulée ou supprimée quand rien d'autre
	 * n'a sorti la date, sinon l'annulation (`DistributionUi::getWithdrawnBy()`).
	 */
	public static function getWithdrawnBy(SubscriptionDistribution $eSubscriptionDistribution): string {

		if($eSubscriptionDistribution['unserved'] and $eSubscriptionDistribution->isCanceled() === FALSE) {
			return s("Non servie");
		}

		return DistributionUi::getWithdrawnBy($eSubscriptionDistribution['distribution'], FALSE);

	}

	/**
	 * Poser l'absence depuis le jeton d'une date. Le panneau ne propose pas un envoi que le geste
	 * refuserait : une date qui accueille un panier reporté, les absences déjà toutes posées, ou un
	 * report sans date pour l'accueillir, remplacent le formulaire par leur raison.
	 *
	 * `$absencesLeft` vaut `NULL` quand le contrat ne pose pas de minimum, donc rien à compter.
	 */
	public function absent(SubscriptionDistribution $eSubscriptionDistribution, ?int $absencesAllowed, ?int $absencesLeft, ?float $amountDeducted, bool $forOther, string $dutyMode): \Panel {

		$eContract = $eSubscriptionDistribution['subscription']['contract'];

		if($eSubscriptionDistribution->acceptRelease() === FALSE) {
			$h = '<div class="util-block-info">'.self::getHosted($eSubscriptionDistribution['eSubscriptionDistributionHosted']).'</div>';
		} else if($absencesLeft === 0) {
			$h = '<div class="util-block-info">'.self::getExhausted($eContract, $absencesAllowed).'</div>';
		} else if(
			$eContract['absence'] === Contract::POSTPONE and
			$eSubscriptionDistribution['cDistributionHost']->empty()
		) {
			$h = '<div class="util-block-info">'.self::getNoHost().'</div>';
		} else {

			// Suit le match de getAbsentFields(). En retenue, le panneau n'a que des phrases : sur deux
			// colonnes, le bouton tomberait au tiers de la largeur, sous des lignes qui la prennent toute.
			// En report, il s'aligne sous le champ de la date d'accueil.
			$form = new \util\FormUi([
				'columns' => match($eContract['absence']) {
					Contract::POSTPONE => 2,
					Contract::DEDUCT => 1
				}
			]);

			$h = $form->openAjax('/amap/subscriptionDistribution:doAbsent');
				$h .= $form->hidden('id', $eSubscriptionDistribution);
				$h .= $this->getAbsentFields($form, $eSubscriptionDistribution, $amountDeducted, $absencesLeft, $forOther, $dutyMode);
			$h .= $form->close();

		}

		return new \Panel(
			id: 'panel-subscription-distribution-absent',
			title: s("Poser une absence"),
			subTitle: self::getSubTitle($eSubscriptionDistribution),
			body: $h
		);

	}

	/**
	 * Poser l'absence depuis le bouton de la fiche : la même pose, la date manquée en premier, que
	 * rien ne choisit d'office. Quand aucune date ne l'accepte, le panneau en donne la raison
	 * (`SubscriptionDistributionLib::getNewAbsentRefusal()`) au lieu d'un formulaire voué au refus.
	 */
	public function absentNew(SubscriptionDistribution $eSubscriptionDistribution, ?string $refusal, ?int $absencesAllowed, ?int $absencesLeft, bool $forOther, string $dutyMode): \Panel {

		$eSubscription = $eSubscriptionDistribution['subscription'];

		if($refusal !== NULL) {

			$reason = match($refusal) {
				'exhausted' => self::getExhausted($eSubscription['contract'], $absencesAllowed),
				'none' => s("Cette souscription ne retient aucune distribution à venir."),
				'delay' => p(
					"Les distributions à venir sont toutes à moins de {value} jour, le délai de prévenance de ce contrat. Passé ce délai, seul le producteur peut encore poser l'absence.",
					"Les distributions à venir sont toutes à moins de {value} jours, le délai de prévenance de ce contrat. Passé ce délai, seul le producteur peut encore poser l'absence.",
					$eSubscription['contract']['absenceDelay']
				),
				'hosted' => s("Les distributions à venir qui acceptent encore une absence accueillent toutes un panier reporté. Pour en poser une sur l'une d'elles, annulez d'abord l'absence dont elle reçoit le panier."),
				'host' => self::getNoHost()
			};

			$h = '<div class="util-block-info">'.$reason.'</div>';

		} else {

			$form = new \util\FormUi();

			$h = $form->openAjax('/amap/subscriptionDistribution:doAbsentNew');
				$h .= $form->hidden('id', $eSubscription);
				$h .= $form->dynamicGroup($eSubscriptionDistribution, 'distribution');
				$h .= $this->getAbsentFields($form, $eSubscriptionDistribution, NULL, $absencesLeft, $forOther, $dutyMode);
			$h .= $form->close();

		}

		$subTitle = encode($eSubscription['customer']->getName());

		return new \Panel(
			id: 'panel-subscription-distribution-absent',
			title: s("Poser une absence"),
			subTitle: $subTitle,
			body: $h
		);

	}

	/**
	 * Ce que les deux panneaux de pose ont en commun après la date manquée. `$amountDeducted`, ce que
	 * la saison perd (`SubscriptionDistributionLib::getAmountDeducted()`), vaut `NULL` en report, qui
	 * ne retire rien, et quand la date n'est pas encore choisie.
	 *
	 * Les permanences tenues ces jours-là se disent juste au-dessus du bouton, au moment de l'envoyer.
	 */
	protected function getAbsentFields(\util\FormUi $form, SubscriptionDistribution $eSubscriptionDistribution, ?float $amountDeducted, ?int $absencesLeft, bool $forOther, string $dutyMode): string {

		$h = match($eSubscriptionDistribution['subscription']['contract']['absence']) {
			Contract::POSTPONE => $form->dynamicGroup($eSubscriptionDistribution, 'postponedTo'),
			Contract::DEDUCT => '<p>'.(($amountDeducted === NULL)
				? s("Le contrat ne reporte pas le panier, et son montant baisse d'autant.")
				: s("Le contrat ne reporte pas le panier, et son montant baisse de {value}.", \util\TextUi::money($amountDeducted))
			).'</p>'
		};

		if($absencesLeft !== NULL) {
			$h .= '<p>'.self::getLeftAfter($absencesLeft - 1, $forOther).'</p>';
		}

		$h .= $this->getDuties($eSubscriptionDistribution, $dutyMode);

		$h .= $form->group(content: $form->submit(s("Poser l'absence")));

		return $h;

	}

	/**
	 * Les permanences tenues aux dates de l'absence (`VolunteerLib::getByCustomersAndDistributions()`) :
	 * l'absence n'annule pas l'inscription, et le bloc dit quoi faire de la permanence. Une personne par
	 * paire de paragraphes, le connecté d'abord, à qui il parle à la deuxième personne.
	 *
	 * Le panneau d'un jeton a déjà sa date sous le titre et dit « ce jour-là » ; celui du bouton, dont la
	 * distribution n'est pas encore choisie, nomme les dates tenues.
	 */
	protected function getDuties(SubscriptionDistribution $eSubscriptionDistribution, string $dutyMode): string {

		if($eSubscriptionDistribution['ccVolunteer']->empty()) {
			return '';
		}

		$day = $eSubscriptionDistribution['distribution']->notEmpty();

		$h = '<div class="util-block-info mt-2">';

			foreach($eSubscriptionDistribution['ccVolunteer'] as $cVolunteer) {

				$eVolunteerFirst = $cVolunteer->first();

				$dates = [];
				$duties = [];

				foreach($cVolunteer as $eVolunteer) {
					$dates[$eVolunteer['duty']['distribution']['id']] = s("le {value}", lcfirst(DistributionUi::getDistributionTitle($eVolunteer['duty']['distribution'])));
					$duties[] = encode($eVolunteer['duty']['name']);
				}

				$several = (count($dates) > 1);

				$h .= '<p><b>'.self::getDutiesWho($eVolunteerFirst, $day ? s("ce jour-là") : \structure\ConfigurationUi::getEnumeration(array_values($dates))).'</b>';

				if($several === FALSE) {
					$h .= ', '.p("au poste {list}", "aux postes {list}", count($duties), ['list' => \structure\ConfigurationUi::getEnumeration($duties)]);
				}

				$h .= '.</p>';

				$h .= '<p>'.self::getDutiesKept($eVolunteerFirst, $cVolunteer->count(), $day, $several, $dutyMode).'</p>';

			}

		$h .= '</div>';

		return $h;

	}

	/** Qui tient la permanence : le connecté, ou une autre fiche que son droit lui laisse lire. */
	protected static function getDutiesWho(Volunteer $eVolunteer, string $when): string {

		if($eVolunteer['mine']) {
			return s("Vous êtes de permanence {when}", ['when' => $when]);
		}

		return s("{name} est de permanence {when}", ['name' => encode(VolunteerUi::getCustomerName($eVolunteer['customer'])), 'when' => $when]);

	}

	/**
	 * Ce que l'absence laisse, et ce que la personne peut en faire. Une seule inscription garde la règle de
	 * l'onglet Permanences : le lien quand « Me désinscrire » s'y rend (`assertDelete()`), la règle du
	 * collectif sinon (`VolunteerUi::getWithoutDelete()`). Plusieurs renvoient à l'onglet Permanences, où
	 * chacune porte la sienne. Sur autrui, le panneau dit seulement que l'inscription tient.
	 */
	protected static function getDutiesKept(Volunteer $eVolunteerFirst, int $volunteers, bool $day, bool $several, string $dutyMode): string {

		if($day) {
			$kept = match($eVolunteerFirst['mine']) {
				TRUE => p("L'absence n'annule pas votre inscription à la permanence.", "L'absence n'annule pas vos inscriptions aux permanences.", $volunteers),
				FALSE => p("L'absence n'annule pas son inscription à la permanence.", "L'absence n'annule pas ses inscriptions aux permanences.", $volunteers)
			};
		} else if($several) {
			$kept = match($eVolunteerFirst['mine']) {
				TRUE => s("Une absence ces jours-là n'annule pas vos inscriptions aux permanences."),
				FALSE => s("Une absence ces jours-là n'annule pas ses inscriptions aux permanences.")
			};
		} else {
			$kept = match($eVolunteerFirst['mine']) {
				TRUE => p("Une absence ce jour-là n'annule pas votre inscription à la permanence.", "Une absence ce jour-là n'annule pas vos inscriptions aux permanences.", $volunteers),
				FALSE => p("Une absence ce jour-là n'annule pas son inscription à la permanence.", "Une absence ce jour-là n'annule pas ses inscriptions aux permanences.", $volunteers)
			};
		}

		if($eVolunteerFirst['mine'] === FALSE) {
			return $kept;
		}

		$link = '<a href="'.VolunteerUi::url($eVolunteerFirst['duty']['distribution']['amap']).'">';

		if($volunteers > 1) {
			return $kept.' '.s("Vous les retrouvez dans l'onglet <link>Permanences</link>.", ['link' => $link]);
		}

		if($eVolunteerFirst->assertDelete()) {
			return $kept.' '.s("Vous pouvez vous désinscrire depuis l'onglet <link>Permanences</link>.", ['link' => $link]);
		}

		return $kept.' '.VolunteerUi::getWithoutDelete($dutyMode, $eVolunteerFirst, $eVolunteerFirst['duty']['distribution']['withYear']);

	}

	/**
	 * Annuler l'absence. Le panneau dit ce que la date retrouve, et d'où revient le panier quand il
	 * avait été reporté : c'est la date d'accueil qui perd quelque chose, et elle n'est pas sur le
	 * jeton qu'on vient de toucher.
	 */
	public function keep(SubscriptionDistribution $eSubscriptionDistribution): \Panel {

		// Une seule colonne : le panneau n'a aucun champ à nommer, et le bouton se range sous la phrase.
		$form = new \util\FormUi(['columns' => 1]);

		$date = lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['distribution']));

		// Une date d'accueil que le producteur n'a pas encore acceptée ne se nomme pas (G9-21 T2).
		if(
			$eSubscriptionDistribution['postponedTo']->notEmpty() and
			$eSubscriptionDistribution->isPostponedToProposed()
		) {
			$sentence = s("Le panier revient au {value}.", $date);
		} else if($eSubscriptionDistribution['postponedTo']->notEmpty()) {
			$arguments = [
				'host' => lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['postponedTo'])),
				'date' => $date
			];
			$sentence = $eSubscriptionDistribution['advanced']
				? s("Le panier avancé au {host} revient au {date}.", $arguments)
				: s("Le panier reporté au {host} revient au {date}.", $arguments);
		} else if($eSubscriptionDistribution['subscription']['contract']['absence'] === Contract::DEDUCT) {
			$sentence = s("La distribution du {value} est de nouveau retenue, et revient dans le montant du contrat.", $date);
		} else {
			$sentence = s("La distribution du {value} est de nouveau retenue.", $date);
		}

		$h = $form->openAjax('/amap/subscriptionDistribution:doKeep');

			$h .= $form->hidden('id', $eSubscriptionDistribution);

			$h .= '<p>'.$sentence.'</p>';

			$h .= $form->group(content: $form->submit(s("Annuler l'absence")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-subscription-distribution-keep',
			title: s("Annuler l'absence"),
			subTitle: self::getSubTitle($eSubscriptionDistribution),
			body: $h
		);

	}

	/**
	 * L'adhérent, le contrat et la date, sous le titre des deux panneaux. Le contrat se nomme même quand
	 * l'adhérent n'en a qu'un : le panneau s'ouvre aussi de la grille des dates et du côté du producteur,
	 * où rien autour ne dit lequel. La formule le suit quand le même jour en porte une autre du contrat.
	 */
	protected static function getSubTitle(SubscriptionDistribution $eSubscriptionDistribution): string {

		$eSubscription = $eSubscriptionDistribution['subscription'];

		$contract = encode($eSubscription['contract']['name']);

		if($eSubscriptionDistribution['formulaShared']) {
			$contract .= ' · '.encode($eSubscription['product']['name']);
		}

		return encode($eSubscription['customer']->getName()).' · '.$contract.' · '.DistributionUi::getDistributionTitle($eSubscriptionDistribution['distribution']);

	}

	/**
	 * Le refus du compte, au même endroit que son message d'erreur : le panneau le montre avant
	 * l'envoi, le geste le lève si on l'envoie quand même.
	 *
	 * Sur une saison, le nombre dit est le maximum d'absences du contrat : les dates qu'un adhérent a
	 * laissées à la souscription en sont déjà (`SubscriptionLib::getAbsencesAllowed()`), et la phrase
	 * les compte avec celles qu'il a posées depuis. Une commande par date compte ses absences sur les
	 * dates signées, `$absencesAllowed`.
	 */
	public static function getExhausted(Contract $eContract, int $absencesAllowed): string {

		$eContract->expects(['profile', 'absencesMax']);

		$absences = match($eContract['profile']) {
			Contract::SEASON_BASKET => $eContract['absencesMax'],
			Contract::ORDER_BY_DATE => $absencesAllowed
		};

		if($absences === 0) {
			return s("Ce contrat ne permet aucune absence.");
		}

		return p(
			"La seule absence que permet ce contrat est déjà posée.",
			"Les {value} absences que permet ce contrat sont déjà posées.",
			$absences
		);

	}

	/**
	 * Le refus d'une date qui accueille un panier reporté, au même endroit que son message d'erreur,
	 * comme `getExhausted()`.
	 */
	public static function getHosted(SubscriptionDistribution $eSubscriptionDistributionHosted): string {

		$origin = lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistributionHosted['distribution']));

		return $eSubscriptionDistributionHosted['advanced']
			? s("Cette date accueille le panier avancé du {value}. Annulez d'abord cette absence pour en poser une ici.", $origin)
			: s("Cette date accueille le panier reporté du {value}. Annulez d'abord cette absence pour en poser une ici.", $origin);

	}

	protected static function getNoHost(): string {
		return s("Aucune autre date à venir de cette souscription ne peut accueillir le panier.");
	}

	protected static function getLeftAfter(int $left, bool $forOther): string {

		if($left === 0) {
			return s("C'est la dernière absence que permet ce contrat.");
		}

		return $forOther
			? p("Après celle-ci, il lui restera {value} absence possible.", "Après celle-ci, il lui restera {value} absences possibles.", $left)
			: p("Après celle-ci, il vous restera {value} absence possible.", "Après celle-ci, il vous restera {value} absences possibles.", $left);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = SubscriptionDistribution::model()->describer($property, [
			'distribution' => s("Distribution manquée"),
			'postponedTo' => s("Reporter le panier au")
		]);

		switch($property) {

			case 'distribution' :

				// Les dates sont celles que la page a posées, celles que le panneau d'un jeton
				// accepterait. Aucune n'est choisie d'office, l'adhérent la désigne lui-même, et le
				// schéma refuse l'envoi sans choix.
				$d->field = function(\util\FormUi $form, SubscriptionDistribution $e) {

					$values = [];

					foreach($e['cSubscriptionDistributionAbsentable'] as $distributionId => $eSubscriptionDistributionAbsentable) {
						$values[$distributionId] = DistributionUi::getDistributionTitle($eSubscriptionDistributionAbsentable['distribution']);
					}

					return $form->select('distribution', $values, NULL);

				};

				break;

			case 'postponedTo' :

				// Les dates d'accueil sont celles que la page a posées, celles qu'accepte
				// `SubscriptionDistribution::acceptHost()`. Une liste déroulante et non des boutons
				// radio : une saison hebdomadaire en propose plus de quarante, comme la dernière
				// distribution de la résiliation (`SubscriptionUi::cancel()`).
				// Aucune date n'est choisie d'office : la première proposée peut précéder la date
				// quittée, et l'étape `missing` refuse l'envoi sans choix.
				$d->field = function(\util\FormUi $form, SubscriptionDistribution $e) {

					$values = [];

					foreach($e['cDistributionHost'] as $eDistribution) {
						$values[$eDistribution['id']] = DistributionUi::getDistributionTitle($eDistribution);
					}

					return $form->select('postponedTo', $values, NULL);

				};

				break;

		}

		return $d;

	}

}
?>
