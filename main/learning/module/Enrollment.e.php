<?php
namespace learning;

class Enrollment extends EnrollmentElement {

	const CUSTOMIZE_CANCELED_BY_COMMUNITY = 'learning-enrollment-canceled-community';

	public static function getSelection(): array {

		return self::getSelectionWithoutCourse() + [
			'course' => Course::getSelectionWithCommunity(),
		];

	}

	/**
	 * Sans la formation, que l'appelant qui la tient déjà accroche à chaque ligne.
	 */
	public static function getSelectionWithoutCourse(): array {

		return parent::getSelection() + [
			'user' => ['firstName'],
		];

	}

	public function canRead(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	/**
	 * La personne retire sa propre demande depuis la fiche ; le réseau l'annule par `canManage()`,
	 * depuis le suivi, et l'e-mail part alors à la personne.
	 */
	public function canCancel(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	/**
	 * Confirmer ou annuler une demande : ce que peut l'équipe qui écrit la formation, comme pour une
	 * date (`DateEnrollment::canManage()`).
	 */
	public function canManage(): bool {

		$this->expects(['course']);

		return $this['course']->canWrite();

	}

	/**
	 * Seule une demande se confirme ou s'annule : une inscription confirmée ne redevient pas une
	 * demande, et une demande annulée ne l'est pas deux fois.
	 */
	public function acceptConfirm(): bool {
		return $this->isRequested();
	}

	public function acceptCancel(): bool {
		return $this->isRequested();
	}

	/**
	 * La personne quitte une formation en ligne de réseau qu'elle suit (décidé le 2026-12-11) : sa
	 * progression reste, et l'inscription suivante la lui rend. Une formation à dates se quitte par sa
	 * date ; celle d'un groupe ou de l'équipe reste lisible sans inscription, la quitter n'en fermerait
	 * pas les leçons.
	 */
	public function canLeave(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	public function acceptLeave(): bool {

		$this->expects(['status', 'course' => ['type', 'community']]);

		return (
			$this['status'] === Enrollment::CONFIRMED and
			$this['course']->isNetwork() and
			$this['course']->isDated() === FALSE
		);

	}

	public function assertLeave(): bool {

		return (
			$this->acceptLeave() and
			$this->canLeave()
		);

	}

	public function isRequested(): bool {

		$this->expects(['status']);

		return ($this['status'] === Enrollment::REQUESTED);

	}

	/**
	 * La personne doit-elle dire si elle demande une prise en charge ? Seulement quand le réseau ne
	 * confirme que ces demandes-là. Le réglage est posé sur la formation par la page
	 * (`EnrollmentLib::getOnlineConfirm()`) : aucune requête ici.
	 */
	public function hasFundingQuestion(): bool {

		$this->expects(['course' => ['onlineConfirm']]);

		return ($this['course']['onlineConfirm'] === \structure\Community::FUNDING);

	}

	/**
	 * Tout compte s'inscrit à une formation qui s'offre à l'inscription (`Course::acceptPublic()`),
	 * sans la lire encore : c'est son inscription qui la lui ouvre.
	 */
	public function canCreate(): bool {

		$this->expects(['user', 'course']);

		return (
			$this['user']->isOnline() and
			(
				$this['course']->canRead() or
				$this['course']->acceptPublic()
			)
		);

	}

	/**
	 * Une formation ne se commence plus une fois l'échéance de la promotion du compte passée. C'est un
	 * état de la fenêtre du compte inscrit, pas un droit : l'API, qui n'appelle que les `accept*`,
	 * le lit aussi. Écrit en `acceptCreate()` et non en `acceptWrite()`, que la suppression d'une
	 * inscription emprunte et qu'un compte figé doit garder.
	 *
	 * Une formation datée ne se commence qu'une fois l'inscription à l'une de ses dates confirmée
	 * par le réseau, ou immédiate si le réseau ne confirme pas : « S'inscrire » sur la date est le
	 * seul geste de la fiche avant, « Commencer » le seul après. Elle peut aussi n'avoir aucune
	 * leçon (son contenu est la journée), et une inscription à une formation vide ne mènerait nulle
	 * part. Un tutoriel de Ouvretaferme se lit sans jamais se commencer. La règle est ici et non dans
	 * l'affichage, pour qu'un POST forgé la lise aussi, et en cinq questions, pour que la page qui
	 * refuse dise laquelle a échoué.
	 */
	public function acceptCreate(): bool {

		$this->expects(['user', 'course']);

		return (
			$this->acceptCourse() and
			$this->acceptDated() and
			$this->acceptLessons() and
			$this->acceptWindow() and
			$this->acceptPause()
		);

	}

	/**
	 * Une formation en ligne dont les inscriptions sont en pause ne se commence plus ; celle d'une
	 * formation datée suit une inscription à une date déjà reçue, que la pause laisse continuer.
	 * Relu sous verrou à l'écriture (`EnrollmentLib::create()`).
	 */
	public function acceptPause(): bool {

		$this->expects(['course' => ['type', 'community', 'enrollmentPaused']]);

		return (
			$this['course']->isDated() or
			$this['course']->isEnrollmentPaused() === FALSE
		);

	}

	/**
	 * Un tutoriel s'ouvre à tous, sans compte (`Course::acceptTutorial()`) : il n'a ni progression à
	 * tenir ni promotion à rejoindre, et la leçon n'y propose que la suivante.
	 */
	public function acceptCourse(): bool {

		$this->expects(['course']);

		return ($this['course']->acceptTutorial() === FALSE);

	}

	public function acceptDated(): bool {

		$this->expects(['user', 'course']);

		return (
			$this['course']->isDated() === FALSE or
			DateEnrollmentLib::hasConfirmed($this['user'], $this['course'])
		);

	}

	public function acceptLessons(): bool {

		$this->expects(['course']);

		return (
			$this['course']->isDated() === FALSE or
			ChapterLib::hasLessons($this['course'])
		);

	}

	/**
	 * L'échéance est celle d'une promotion : une formation de réseau n'en a pas, elle se commence
	 * tant qu'elle est publiée.
	 */
	public function acceptWindow(): bool {

		$this->expects(['user', 'course']);

		if($this['course']->isNetwork()) {
			return TRUE;
		}

		$eShare = ShareLib::getWindowByUserAndCourse($this['user'], $this['course']);

		return (
			$eShare->empty() or
			$eShare->acceptProgress()
		);

	}

	public static function properties(\PropertyList $l): void {

		// « Aucune, à titre personnel » poste une chaîne vide ; rien de coché ne poste rien, et le
		// cast ferait des deux le même élément vide. La valeur brute n'est pas typée : un POST
		// forgé peut porter un tableau.
		$l->property('structure')
			->addBeforeCast('chosen', fn(mixed $structure): bool => $structure !== NULL)
			->addAfterCheck('owned', function(\structure\Structure $eStructure): bool {

				if($eStructure->empty()) {
					return TRUE;
				}

				return EnrollmentLib::getStructures()->offsetExists($eStructure['id']);

			});

		// Aucun choix n'est coché d'avance, pour que la personne réponde : rien de posté est un refus,
		// et non un « non ». La chaîne vide en est un aussi, que la conversion rendrait à NULL sans
		// rien refuser. La propriété n'est construite que là où la question se pose
		// (`EnrollmentLib::getPropertiesCreate()`).
		$l->property('fundingRequested')
			->addBeforeCast('chosen', fn(mixed $fundingRequested): bool => ($fundingRequested !== NULL and $fundingRequested !== ''));

		$l->property('vivea')->required();

		// La case des conditions, comme sur une date (`DateEnrollment::properties()`) : une
		// pseudo-propriété, qui pose l'heure de l'acceptation et n'écrit rien d'autre.
		$l->property('conditions')
			->addBeforeCast('accepted', function(mixed $value): bool {

				if($value === NULL or $value === '') {
					return FALSE;
				}

				$this['conditionsAcceptedAt'] = \Clock::datetime();

				return TRUE;

			});

		// Le prénom du compte, demandé quand le compte n'en a pas : la règle du compte l'admet vide sur un
		// compte privé, mais le réseau en a besoin. Il ne s'écrit que sur un compte qui n'en a pas en base,
		// par `\user\UserLib::update()` avec le reste du compte (`DateEnrollmentLib::updateUser()`), et se
		// juge par le `build()` du compte. Une pseudo-propriété : l'inscription n'a pas de prénom.
		$l->property('firstName')
			->addBeforeCast('account', function(mixed $firstName): bool {

				if($this->isFirstNameMissing() === FALSE) {
					return TRUE;
				}

				if(
					is_string($firstName) === FALSE or
					str_trim($firstName) === ''
				) {
					return FALSE;
				}

				// Le refus du compte se pose sous le même champ (`user\User::firstName.*`).
				$this['eUserPersonal']->build(['firstName'], ['firstName' => $firstName]);

				return TRUE;

			});

		DateEnrollment::propertiesPersonal($l);

	}

	/**
	 * Le compte n'avait pas de prénom en base à l'ouverture (`EnrollmentLib::preparePersonal()`) : le
	 * panneau le demande, et lui seul l'écrit.
	 */
	public function isFirstNameMissing(): bool {

		$this->expects(['firstNameMissing']);

		return $this['firstNameMissing'];

	}

	/**
	 * Ce que l'inscription à une formation en ligne de réseau demande (décidé le 2026-12-10), sur le
	 * modèle de `DateEnrollment::getPersonalAsked()` : tout à une personne que VIVEA finance, le
	 * téléphone et l'adresse quand la formation se paie, que sa facture porte. Le statut
	 * professionnel ne s'y demande pas, et donc pas non plus la règle d'un professionnel qui paie.
	 * Sinon rien.
	 *
	 * @return array<string, bool>
	 */
	public function getPersonalAsked(): array {

		if($this->hasPersonalFields() === FALSE) {
			return [];
		}

		if(
			$this['vivea'] === Enrollment::FARMER and
			$this->hasViveaQuestion()
		) {
			return ['phone' => TRUE, 'birthDate' => TRUE, 'sex' => TRUE, 'deliveryAddress' => TRUE];
		}

		if($this->isPriced()) {
			return ['phone' => TRUE, 'deliveryAddress' => TRUE];
		}

		return [];

	}

	/**
	 * La formation se paie : son prix « Autre public », celui d'une personne que VIVEA ne finance pas,
	 * dépasse 0.
	 */
	public function isPriced(): bool {

		$this->expects(['course' => ['price']]);

		$price = $this['course']->getPrice();

		return (
			$price !== NULL and
			$price > 0.0
		);

	}

	/**
	 * Le panneau d'inscription s'ouvre avant tout envoi : la seule règle du bouton, du panneau, de
	 * `enrollment:doCreate` et de `account:doCreate` (décidé le 2026-12-10). Il s'ouvre quand
	 * l'inscription peut partir en demande, et sur une formation en ligne de réseau dès qu'il y a
	 * quelque chose à donner, choisir ou accepter : un prix au-dessus de 0, une question du réseau,
	 * ses conditions, le statut VIVEA, ou le prénom d'un compte qui n'en a pas. Sinon « S'inscrire »
	 * inscrit en un clic, et le serveur juge le même envoi par le même `build()`. Un prix non renseigné
	 * n'ouvre rien : il ne se paie pas. Le prix d'un public pris en charge non plus : il se règle hors
	 * ligne avec l'organisme, et la question VIVEA ouvre déjà le panneau de qui le paierait.
	 * L'élément est celui de `EnrollmentLib::preparePersonal()`.
	 */
	public function hasPanel(): bool {

		$this->expects(['cEnrollmentQuestion', 'course' => ['onlineConfirm', 'price']]);

		if($this['course']->acceptEnrollmentRequest()) {
			return TRUE;
		}

		if($this->hasPersonalFields() === FALSE) {
			return FALSE;
		}

		return (
			$this->isPriced() or
			$this['cEnrollmentQuestion']->notEmpty() or
			$this->hasConditions() or
			$this->hasViveaQuestion() or
			$this->isFirstNameMissing()
		);

	}

	/**
	 * Les champs personnels et les questions du réseau se demandent (`Course::isEnrollmentPersonal()`) :
	 * `EnrollmentLib::preparePersonal()` a posé le réseau, vide sinon.
	 */
	public function hasPersonalFields(): bool {

		$this->expects(['eStructureCommunity']);

		return $this['eStructureCommunity']->notEmpty();

	}

	/**
	 * Les conditions du réseau, sous la même règle que les champs personnels.
	 */
	public function hasConditions(): bool {

		return (
			$this->hasPersonalFields() and
			$this['eStructureCommunity']->getCommunity('learningConditions') !== NULL
		);

	}

	/**
	 * Comme `DateEnrollment::hasViveaQuestion()`, sur les financeurs de la formation.
	 */
	public function hasViveaQuestion(): bool {

		if($this->hasPersonalFields() === FALSE) {
			return FALSE;
		}

		$this->expects(['course' => ['funding']]);

		$funding = $this['course']->getFunding();

		return (
			$funding !== NULL and
			$funding->value(Course::VIVEA)
		);

	}

	/**
	 * Comme `DateEnrollment::getPhone()` : les colonnes de la ligne seules.
	 */
	public function getPhone(): ?string {

		$this->expects(['phone']);

		return $this['phone'];

	}

	public function getBirthDate(): ?string {

		$this->expects(['birthDate']);

		return $this['birthDate'];

	}

	public function getSex(): ?string {

		$this->expects(['sex']);

		return $this['sex'];

	}

	public function getAddress(): ?string {

		return DateEnrollment::getAddressLines($this);

	}

}
?>
