<?php
namespace amap;

class MembershipRequest extends MembershipRequestElement {

	const FIELD_ADDRESS = 'address';
	const FIELD_HOUSEHOLD = 'household';
	const FIELD_CHARTER = 'charter';

	/**
	 * Les champs facultatifs du formulaire, dans l'ordre où ils s'y affichent, et la liste que
	 * `Configuration.formFields` a le droit de contenir.
	 *
	 * Fermée parce que c'est elle que l'étape `opened` juge : une clé qu'un POST forgé ajoute au
	 * json n'entre pas, et une clé retirée d'ici disparaît des demandes qui la portaient sans
	 * qu'aucune écriture ne soit nécessaire. Prénom, nom, courriel et téléphone n'y sont pas : ce
	 * sont des colonnes typées, toujours demandées, que `build()` juge une par une.
	 */
	const FIELDS = [
		MembershipRequest::FIELD_ADDRESS,
		MembershipRequest::FIELD_HOUSEHOLD,
		MembershipRequest::FIELD_CHARTER
	];

	/**
	 * Le nombre de secondes entre deux envois du lien de confirmation : le serveur refuse un renvoi plus
	 * proche, et la page grise le bouton pendant ce temps.
	 */
	const RESEND_DELAY = 60;

	public static function getSelection(): array {

		return parent::getSelection() + [
			// La structure en entier : l'acceptation crée un client, qui prend le pays de l'AMAP, et les
			// trois courriels passent par son en-tête. Une sous-sélection plus courte les ferait lever sur
			// une propriété manquante, loin d'ici.
			'amap' => \structure\StructureElement::getSelection(),
			'customer' => ['firstName', 'lastName', 'name', 'type', 'status', 'email'],
			'membership' => ['status', 'startAt', 'endAt', 'amount', 'source'],
			'method' => ['fqn', 'name']
		];

	}

	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * ⚠️ Épinglé, l'héritage coupé : `acceptCreate`/`acceptUpdate`/`acceptDelete` retombent tous sur
	 * `acceptWrite()`, et une règle d'état qui lirait `status` refuserait la création, une demande
	 * neuve n'en portant pas au `getCreateElement()`.
	 *
	 * Le formulaire éteint ferme la création ici et non seulement sur la route : `ModuleApi`
	 * n'appelle que les `accept*`, et la porte serait invisible depuis une API à venir. Le collectif
	 * fermé aussi : adhérer est un engagement nouveau, que la porte des écrans de l'adhérent
	 * (`CustomerLib::acceptSpace()`) laisserait passer à qui suit encore une souscription.
	 */
	public function acceptCreate(): bool {

		$this->expects(['amap' => ['type', 'status'], 'eConfiguration']);

		return (
			$this['amap']->isAmap() and
			$this['amap']->active() and
			$this['eConfiguration']->hasFeature('form')
		);

	}

	public function canAccept(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * Le bureau ne tranche qu'une demande dont l'adresse est confirmée : il ne voit pas les autres.
	 * Une AMAP fermée n'en accepte plus, accepter faisant entrer un adhérent ; elle peut encore refuser.
	 * Le formulaire éteint ferme les deux réponses comme il ferme l'écran des demandes : une
	 * fonctionnalité éteinte ne garde pas de porte par une autre voie. La demande reste en base et se
	 * tranche de nouveau quand le formulaire se rallume.
	 */
	public function acceptAccept(): bool {

		$this->expects(['status', 'confirmedAt', 'amap' => ['status']]);

		return (
			$this['status'] === MembershipRequest::WAITING and
			$this['confirmedAt'] !== NULL and
			$this['amap']->active() and
			$this['amap']->conf(Configuration::class)->hasFeature('form')
		);

	}

	/**
	 * Une demande reçue sans cotisation, file pleine ou collectif sans tarif à ce moment, n'a pas de
	 * tarif que le foyer ait choisi : le bureau le choisit en acceptant, parmi ceux du jour que porte
	 * `$eConfiguration`. Une demande dont l'acceptation reprend l'adhésion qui court ne fait rien
	 * encaisser (`isMembershipCovered()`) : aucun tarif n'est alors à choisir.
	 */
	public function isPriceChosenOnAccept(Configuration $eConfiguration): bool {

		$this->expects(['amount']);

		return (
			$this['amount'] === NULL and
			$eConfiguration->hasMembershipPrice() and
			$this->isMembershipCovered() === FALSE
		);

	}

	/**
	 * Une demande qui accompagne une invitation à partager ne sert qu'à faire entrer le foyer dans le
	 * partage, qui exige une adhésion qui court, jamais un renouvellement : quand sa fiche en a déjà une,
	 * l'acceptation la reprend au lieu d'en écrire une seconde au lendemain de son échéance. Une demande
	 * du formulaire public sans invitation renouvelle, elle (CL-74).
	 *
	 * `eMembershipCurrent` est l'adhésion valide et non échue de la fiche, vide sans fiche ou sans
	 * adhésion ; `cSubscriptionInvitation` les invitations qui attendent la décision du bureau.
	 */
	public function isMembershipCovered(): bool {

		$this->expects(['cSubscriptionInvitation', 'eMembershipCurrent']);

		return (
			$this['cSubscriptionInvitation']->notEmpty() and
			$this['eMembershipCurrent']->notEmpty()
		);

	}

	/** Les deux questions d'un coup, pour l'écran : un geste offert là où l'action refusera fait porter la règle au bureau, après coup. */
	public function assertAccept(): bool {
		return ($this->acceptAccept() and $this->canAccept());
	}

	public function canRefuse(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/** Le formulaire éteint ferme le refus comme l'acceptation (`acceptAccept()`). */
	public function acceptRefuse(): bool {

		$this->expects(['status', 'confirmedAt', 'amap']);

		return (
			$this['status'] === MembershipRequest::WAITING and
			$this['confirmedAt'] !== NULL and
			$this['amap']->conf(Configuration::class)->hasFeature('form')
		);

	}

	/**
	 * Le lien de l'e-mail vaut tant que le délai du collectif court, compté depuis la demande : un
	 * renvoi ne le prolonge pas, la purge effaçant la demande au même terme.
	 */
	public function acceptConfirm(): bool {

		$this->expects(['status', 'createdAt', 'eConfiguration' => ['formConfirmDays']]);

		return (
			$this['status'] === MembershipRequest::WAITING and
			$this->getConfirmExpiresAt() > \Clock::datetime()
		);

	}

	public function getConfirmExpiresAt(): string {

		$this->expects(['createdAt', 'eConfiguration' => ['formConfirmDays']]);

		return date('Y-m-d H:i:s', strtotime($this['createdAt'].' +'.$this['eConfiguration']['formConfirmDays'].' days'));

	}

	/** Le délai d'une minute entre deux envois n'est pas un état mais une borne de débit : `MembershipRequestLib::resend()` la tient, avec son message. */
	public function acceptResend(): bool {

		$this->expects(['confirmedAt']);

		return (
			$this['confirmedAt'] === NULL and
			$this->acceptConfirm()
		);

	}

	/** La borne de débit que `acceptResend()` laisse de côté, lue par le renvoi et par la redemande. */
	public function isResendTooSoon(): bool {

		$this->expects(['sentAt']);

		return (strtotime($this['sentAt']) + self::RESEND_DELAY > \Clock::timestamp());

	}

	/**
	 * Le compte prouve-t-il l'adresse postée. Il faut les deux : un compte non vérifié porte une
	 * adresse que personne n'a reçue, et un compte vérifié ne prouve que la sienne, pas celle qu'il tape.
	 */
	public function isEmailProvedBy(\user\User $eUser): bool {

		$this->expects(['email']);

		return (
			$eUser->notEmpty() and
			$eUser->isVerified() and
			mb_strtolower($eUser['email']) === mb_strtolower($this['email'])
		);

	}

	/** Le jeton du lien de confirmation, du même format que celui d'une invitation (`quotation\Invitation`). */
	public function getNewToken(): string {
		return bin2hex(random_bytes(15));
	}

	public function assertRefuse(): bool {
		return ($this->acceptRefuse() and $this->canRefuse());
	}

	/** Ce que le foyer a répondu à un champ facultatif, et NULL quand il ne l'a pas rempli ou que le collectif ne le demande pas. */
	public function getField(string $field): string|int|bool|null {

		$this->expects(['fields']);

		return $this['fields'][$field] ?? NULL;

	}

	public static function properties(\PropertyList $l): void {

		// Le formulaire poste l'identifiant du tarif, et la demande en fige le nom : c'est lui que
		// l'écran du bureau montre, même si le tarif est renommé ou retiré depuis. L'étape passe donc
		// avant le cast, sur ce qui est posté.
		$l->property('priceName')
			->replaceArgument(fn() => 'price')
			->addBeforeCast('offered', function(mixed &$value): bool {

				$this->expects(['eConfiguration' => ['cMembershipPrice']]);

				if(
					is_string($value) === FALSE or
					ctype_digit($value) === FALSE or
					$this['eConfiguration']['cMembershipPrice']->offsetExists((int)$value) === FALSE
				) {
					return FALSE;
				}

				$value = $this['eConfiguration']['cMembershipPrice'][(int)$value]['name'];

				return TRUE;

			});

		// Quand le formulaire ne propose pas de moyen, la demande n'en porte aucun ; sinon, le moyen
		// est l'un des acceptés. La même méthode décide des deux (`Configuration::asksMembershipMethod()`).
		$l->property('method')
			->addAfterCheck('accepted', function(\payment\Method $eMethod): bool {

				$this->expects(['eConfiguration' => ['cMethodAccepted']]);

				if($this['eConfiguration']->asksMembershipMethod() === FALSE) {
					return $eMethod->empty();
				}

				return (
					$eMethod->notEmpty() and
					$this['eConfiguration']['cMethodAccepted']->offsetExists($eMethod['id'])
				);

			});

		// Comme `opened` plus bas, l'étape écarte sans refuser : un contrat qui a rouvert une place ou
		// fermé depuis que la page est rendue n'est pas une faute du foyer.
		$l->property('contracts')
			->addAfterCast('full', function(?array &$contracts): bool {

				$this->expects(['cContractFull']);

				// Comparé en chaînes : le formulaire poste des chaînes, une API des entiers.
				// NULL quand rien n'est coché, le groupe de cases ne postant alors rien.
				$posted = ($contracts === NULL) ? [] : array_map(strval(...), array_filter($contracts, is_scalar(...)));
				$kept = [];

				foreach($this['cContractFull']->getIds() as $contract) {

					if(in_array((string)$contract, $posted, TRUE)) {
						$kept[] = $contract;
					}

				}

				// Une seule écriture du « rien demandé » : la colonne vide, comme les demandes d'avant.
				$contracts = ($kept === []) ? NULL : $kept;

				return TRUE;

			});

		$l->property('fields')
			// Une normalisation va avant le contrôle du schéma, qui juge alors la valeur normalisée.
			// L'étape ne refuse jamais : une clé que le collectif n'ouvre pas est écartée, pas
			// reprochée au foyer, qui ne l'a pas vue. Elle n'a donc pas de clé dans `AlertUi`.
			->addAfterCast('opened', function(array &$fields, \PropertyList $l): bool {

				$this->expects(['eConfiguration' => ['formFields', 'charter']]);

				$values = [];

				foreach(array_intersect(MembershipRequest::FIELDS, $this['eConfiguration']->getFormFieldsAsked()) as $field) {

					$posted = $fields[$field] ?? NULL;

					$value = match($field) {
						MembershipRequest::FIELD_ADDRESS => is_string($posted) ? trim($posted) : '',
						MembershipRequest::FIELD_HOUSEHOLD => is_scalar($posted) ? (int)$posted : 0,
						MembershipRequest::FIELD_CHARTER => ($posted === '1' or $posted === 1 or $posted === TRUE)
					};

					// Une réponse laissée vide ne s'écrit pas : le json ne porte que ce que le foyer a
					// répondu, et l'écran du bureau lit son absence plutôt qu'une chaîne vide.
					if($value === '' or $value === 0 or $value === FALSE) {
						continue;
					}

					$values[$field] = $value;

				}

				$fields = $values;

				return TRUE;

			})
			->addAfterCheck('charter', function(array $fields): bool {

				$this->expects(['eConfiguration' => ['formFields', 'charter']]);

				// Rend TRUE sans regarder la valeur quand le collectif ne demande pas la charte : le
				// schéma reste devant cette étape, d'où `addAfterCheck` et non `replaceCheck`.
				if(in_array(MembershipRequest::FIELD_CHARTER, $this['eConfiguration']->getFormFieldsAsked(), TRUE) === FALSE) {
					return TRUE;
				}

				// `opened` n'a gardé la clé que pour une case cochée : son absence est le refus.
				return array_key_exists(MembershipRequest::FIELD_CHARTER, $fields);

			});

	}

}
?>
