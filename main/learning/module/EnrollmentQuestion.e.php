<?php
namespace learning;

/**
 * Une question qu'un réseau pose à ses formations, à l'inscription (`ENROLLMENT`), à côté des champs
 * que le produit demande déjà (`DateEnrollmentLib::getPropertiesCreate()`), ou dans le questionnaire
 * de satisfaction d'une date (`SURVEY`). Les deux usages ne se mêlent jamais : chaque lecture d'une
 * portée nomme le sien. Sans formation, elle est posée sur chacune de ses formations qui ne l'écarte
 * pas (`EnrollmentQuestionExclusion`), dans l'ordre du réseau ; avec une formation, elle n'est posée
 * que là, après celles du réseau, sauf quand elle en remplace une (`replaces`), à sa place.
 *
 * Une réponse garde le libellé du jour où elle a été donnée (`EnrollmentAnswer::label`, et pour un
 * questionnaire la copie envoyée, `SurveyQuestion`) : le libellé et les choix restent modifiables, le
 * type se fige dès la première réponse ou le premier envoi, et une question supprimée passe à
 * `DELETED` pour que ses réponses restent lisibles.
 */
class EnrollmentQuestion extends EnrollmentQuestionElement {

	/**
	 * Au-dessous, une question n'offre pas de choix. Au-dessus de 7, les libellés copiés d'une réponse
	 * à choix multiples ne tiendraient plus dans `EnrollmentAnswer::value` (7 fois 250 caractères et
	 * leurs sauts de ligne restent sous 2 000).
	 */
	const CHOICES_MIN = 2;
	const CHOICES_MAX = 7;

	/**
	 * Les questions actives d'un réseau, puis celles d'une formation : un formulaire d'inscription
	 * reste lisible, et le plus long relevé (FRAB AuRA, 16 champs dont 7 du produit) en est loin.
	 */
	const QUESTIONS_MAX = 20;

	/**
	 * Les types que chaque usage propose, dans l'ordre du panneau. Une date, un oui ou non ou une case
	 * à cocher n'ont pas de sens dans un avis ; une réponse longue ou une échelle n'en ont pas à
	 * l'inscription.
	 */
	public static function getTypes(string $kind): array {

		return match($kind) {
			EnrollmentQuestion::ENROLLMENT => [EnrollmentQuestion::TEXT, EnrollmentQuestion::DATE, EnrollmentQuestion::SINGLE, EnrollmentQuestion::MULTIPLE, EnrollmentQuestion::YES_NO, EnrollmentQuestion::CHECK],
			EnrollmentQuestion::SURVEY => [EnrollmentQuestion::SINGLE, EnrollmentQuestion::MULTIPLE, EnrollmentQuestion::TEXT, EnrollmentQuestion::LONG, EnrollmentQuestion::SCALE],
		};

	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'community' => ['name', 'type', 'communityType'],
			'course' => ['name', 'community'],
			'replaces' => ['label'],
			'cEnrollmentChoice' => new EnrollmentChoiceModel()
				->select(['id', 'question', 'label', 'position'])
				->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
				->delegateCollection('question', index: 'id'),
		];

	}

	public function isCourse(): bool {

		$this->expects(['course']);

		return $this['course']->notEmpty();

	}

	public function isSurvey(): bool {

		$this->expects(['kind']);

		return ($this['kind'] === EnrollmentQuestion::SURVEY);

	}

	public function isReplacement(): bool {

		$this->expects(['replaces']);

		return $this['replaces']->notEmpty();

	}

	public function isScale(): bool {

		$this->expects(['type']);

		return ($this['type'] === EnrollmentQuestion::SCALE);

	}

	/**
	 * « Autre », à préciser, ne se propose qu'au choix unique d'un questionnaire : à l'inscription, un
	 * réseau ajoute le choix qui lui manque.
	 */
	public function acceptOther(): bool {

		$this->expects(['kind', 'type']);

		return (
			$this->isSurvey() and
			$this['type'] === EnrollmentQuestion::SINGLE
		);

	}

	public function hasChoices(): bool {

		$this->expects(['type']);

		return in_array($this['type'], [EnrollmentQuestion::SINGLE, EnrollmentQuestion::MULTIPLE], TRUE);

	}

	/**
	 * Qui a le droit complet sur les formations du réseau, et les écrit donc (`Course::canWrite()`) : une
	 * question de formation se lit et s'écrit par les mêmes. `canWrite()` retombe ici.
	 */
	public function canRead(): bool {

		$this->expects(['community']);

		return $this['community']->getMember()->isRole('learning', \structure\Role::FULL);

	}

	/**
	 * Seul un réseau inscrit à ses formations par un formulaire : un groupe de formation ou l'équipe
	 * n'ont pas de question à poser.
	 */
	public function acceptWrite(): bool {

		$this->expects(['community', 'status']);

		return (
			$this['status'] === EnrollmentQuestion::ACTIVE and
			$this['community']->acceptLearning() and
			$this['community']->isNetwork()
		);

	}

	/**
	 * `label.full` borne le nombre de questions actives de la portée de la question, le réseau ou sa
	 * formation, dans son usage, et seulement à la création : une question modifiée ne s'ajoute à rien,
	 * une remplaçante non plus. Le type figé d'une question répondue ne se construit pas
	 * (`EnrollmentQuestionLib::getPropertiesUpdate()`), et celui d'une remplaçante est celui de la
	 * question qu'elle remplace (`EnrollmentQuestionLib::getReplacementElement()`).
	 *
	 * `replaces` ne se construit qu'à la création d'une remplaçante : la question remplacée est une
	 * question active du réseau de la formation, du même usage et du même type, que la formation ne
	 * remplace pas encore.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('label')
			->addAfterCheck('full', fn(string $label, \PropertyList $l): bool => (
				$l->for !== 'create' or
				$this->isReplacement() or
				EnrollmentQuestionLib::countByScope($this) < EnrollmentQuestion::QUESTIONS_MAX
			));

		$l->property('type')
			->addAfterCheck('kind', fn(string $type): bool => in_array($type, EnrollmentQuestion::getTypes($this['kind']), TRUE));

		$l->property('scaleLow')
			->addAfterCheck('scale', fn(?string $scaleLow): bool => ($this->isScale() === FALSE or $scaleLow !== NULL));

		$l->property('scaleHigh')
			->addAfterCheck('scale', fn(?string $scaleHigh): bool => ($this->isScale() === FALSE or $scaleHigh !== NULL));

		$l->property('replaces')
			->addAfterCheck('network', fn(EnrollmentQuestion $eEnrollmentQuestionReplaced): bool => (
				$eEnrollmentQuestionReplaced->notEmpty() and
				EnrollmentQuestionLib::acceptReplace($this, $eEnrollmentQuestionReplaced)
			));

	}

}
?>
