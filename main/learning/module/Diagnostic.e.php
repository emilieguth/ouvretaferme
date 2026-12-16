<?php
namespace learning;

/**
 * Le diagnostic de positionnement d'une personne pour un réseau (`DiagnosticLib`) : ses réponses, le
 * résultat figé à l'envoi et, quand elle en fait la demande, l'échange avec le réseau.
 *
 * La personne lit son diagnostic, connectée ; le réseau le lit par l'inscription qui le porte
 * (`DateEnrollment::diagnostic`), sous le droit de l'inscription.
 */
class Diagnostic extends DiagnosticElement {

	// Les domaines des bases du niveau 1, dont dépend la règle bloquante, puis ceux du niveau 2.
	const BASIC = ['doc', 'tre', 'mar'];
	const ADVANCED = ['cout', 'fin', 'sim', 'pil'];

	// Le rang de « Autre » à Q4 et à Q5, que suit un champ libre.
	const Q4_OTHER = 8;
	const Q5_OTHER = 7;

	// La longueur du texte qui précise « Autre », au-delà de laquelle il se coupe.
	const OTHER_LENGTH = 200;

	const ACQUIRED_BASIC = 75;
	const ACQUIRED_ADVANCED = 67;
	const DISCOVER_BELOW = 34;

	const THRESHOLD_BEGINNER = 35;
	const THRESHOLD_CALL = 60;
	const THRESHOLD_ADVANCED = 75;
	const BONUS_V7 = 10;
	const BEYOND_ADVANCED = 85;

	/**
	 * Le niveau d'une formation que le diagnostic recommande (`Course::diagnostic`).
	 */
	public static function getCourseLevel(Course $eCourse): int {

		$eCourse->expects(['diagnostic']);

		return match($eCourse['diagnostic']) {
			Course::LEVEL_1 => 1,
			Course::LEVEL_2 => 2
		};

	}

	/**
	 * L'état d'un domaine à son pourcentage : acquis à 75 % pour les bases et 67 % pour le niveau 2, à
	 * découvrir sous 34 %, en construction entre les deux.
	 */
	public static function getStatus(string $domain, int $percent): string {

		$acquired = in_array($domain, self::BASIC, TRUE) ? self::ACQUIRED_BASIC : self::ACQUIRED_ADVANCED;

		if($percent >= $acquired) {
			return 'acquired';
		} else if($percent >= self::DISCOVER_BELOW) {
			return 'building';
		} else {
			return 'discover';
		}

	}

	/**
	 * Les domaines que le profil montre, avec leur pourcentage (`DiagnosticLib::fill()`) : ceux du
	 * niveau 2 seulement quand leurs questions ont été posées.
	 *
	 * @return array<string, int>
	 */
	public function getProfile(): array {

		$this->expects(['computed']);

		$profile = [];

		foreach($this['computed']['domains'] as $domain => $percent) {

			if(
				$percent === NULL or (
					$this['computed']['advanced'] === FALSE and
					in_array($domain, self::ADVANCED, TRUE)
				)
			) {
				continue;
			}

			$profile[$domain] = $percent;

		}

		return $profile;

	}

	public function canRead(): bool {

		$this->expects(['user']);

		return $this['user']->isOnline();

	}

	/**
	 * Le niveau que le résultat recommande : le cas à décider en concertation conseille le niveau 1, le
	 * niveau 2 après échange reste le niveau 2.
	 */
	public function getLevel(): int {

		$this->expects(['result']);

		return match($this['result']) {
			self::LEVEL_1, self::CONCERTATION => 1,
			self::LEVEL_2, self::CALL => 2
		};

	}

	/**
	 * Les deux résultats que le réseau confirme avec la personne, qui seuls proposent l'échange (décidé le
	 * 2026-12-13).
	 */
	public function isToDiscuss(): bool {

		$this->expects(['result']);

		return in_array($this['result'], [self::CONCERTATION, self::CALL], TRUE);

	}

	public function hasCall(): bool {

		$this->expects(['callAt']);

		return ($this['callAt'] !== NULL);

	}

	/**
	 * L'échange se demande une fois, sur un résultat à discuter.
	 */
	public function acceptCall(): bool {

		return (
			$this->isToDiscuss() and
			$this->hasCall() === FALSE
		);

	}

	/**
	 * Les réponses postées, réduites aux clés et aux rangs que le diagnostic connaît : le reste du POST ne
	 * s'écrit pas en base. Une valeur hors des options est écartée, l'étape restant alors à répondre.
	 * QA et V7 ne se posent qu'à porte ouverte : quand les réponses des bases la referment, leurs réponses
	 * s'effacent, que le calcul ne lirait pas et que la fiche montrerait comme posées.
	 */
	public static function readAnswers(array $input): array {

		$answers = [];

		foreach(DiagnosticLib::SITUATION as $key => $options) {
			$answers[$key] = self::readOption($input[$key] ?? NULL, $options);
		}

		foreach(['Q3', 'TB', 'VM', 'V2', 'TB2', 'V7'] as $step) {
			$answers[$step] = self::readOption($input[$step] ?? NULL, count(DiagnosticLib::POINTS[$step]));
		}

		foreach(['Q4', 'Q5'] as $step) {

			$values = is_array($input[$step] ?? NULL) ? $input[$step] : [];

			$options = [];

			foreach($values as $value) {
				$option = self::readOption($value, count(DiagnosticLib::POINTS[$step]));
				if($option !== NULL) {
					$options[] = $option;
				}
			}

			$options = array_values(array_unique($options));
			sort($options);

			$answers[$step] = ($options === []) ? NULL : $options;

		}

		foreach(DiagnosticLib::GRIDS as $step => $domains) {

			$values = is_array($input[$step] ?? NULL) ? $input[$step] : [];

			$levels = [];

			foreach(array_keys($domains) as $row) {
				$levels[$row] = self::readOption($values[$row] ?? NULL, 3);
			}

			$answers[$step] = $levels;

		}

		foreach(['Q4other' => ['Q4', self::Q4_OTHER], 'Q5other' => ['Q5', self::Q5_OTHER]] as $key => [$step, $other]) {

			$text = is_string($input[$key] ?? NULL) ? trim($input[$key]) : '';

			$answers[$key] = (
				$text !== '' and
				in_array($other, $answers[$step] ?? [], TRUE)
			) ? mb_substr($text, 0, self::OTHER_LENGTH) : NULL;

		}

		if(
			DiagnosticLib::isAnsweredUntil($answers, 'V2') and
			DiagnosticLib::isGateOpen($answers) === FALSE
		) {
			$answers['QA'] = array_fill_keys(array_keys(DiagnosticLib::GRIDS['QA']), NULL);
			$answers['V7'] = NULL;
		}

		return $answers;

	}

	protected static function readOption(mixed $value, int $options): ?int {

		if(
			is_string($value) === FALSE and
			is_int($value) === FALSE
		) {
			return NULL;
		}

		if(ctype_digit((string)$value) === FALSE) {
			return NULL;
		}

		$option = (int)$value;

		return ($option < $options) ? $option : NULL;

	}

	/**
	 * Les champs de l'étape restés sans réponse, nommés comme le formulaire les poste : une liste de la
	 * situation, une ligne d'une grille, ou la question entière quand elle tient en un seul choix.
	 */
	protected static function getUnanswered(array $answers, string $step): array {

		return array_values(match($step) {
			'Q1' => array_map(
				fn(string $key): string => 'answers['.$key.']',
				array_filter(array_keys(DiagnosticLib::SITUATION), fn(string $key): bool => ($answers[$key] ?? NULL) === NULL)
			),
			'Q7', 'QA' => array_map(
				fn(int $row): string => 'answers['.$step.']['.$row.']',
				array_filter(array_keys(DiagnosticLib::GRIDS[$step]), fn(int $row): bool => ($answers[$step][$row] ?? NULL) === NULL)
			),
			default => DiagnosticLib::isAnswered($answers, $step) ? [] : ['answers['.$step.']'],
		});

	}

	public static function properties(\PropertyList $l): void {

		// Les réponses se valident étape par étape : `step` est l'étape qu'on quitte, et toutes celles
		// qui la précèdent doivent être répondues, le formulaire les portant d'une étape à l'autre.
		// « Retour » envoie l'étape sans la juger, pour qu'une réponse manquante n'empêche pas de reculer.
		$l->property('answers')
			->addBeforeCast('shape', function(mixed &$answers): bool {

				$answers = self::readAnswers(is_array($answers) ? $answers : []);

				return TRUE;

			})
			->addAfterCheck('step', function(array $answers, \PropertyList $l): bool {

				if(
					($l->input['direction'] ?? NULL) === 'back' or
					DiagnosticLib::isAnsweredUntil($answers, $this['step'])
				) {
					return TRUE;
				}

				// Un fail par champ sans réponse, sur son propre wrapper : seul ce champ passe en rouge, et
				// sans message, le rouge suffit (décidé le 2026-12-13). Sans champ manquant sur l'étape, c'est
				// une étape précédente qui manque, et le refus vise le bloc entier.
				$wrappers = self::getUnanswered($answers, $this['step']);

				if($wrappers === []) {
					return FALSE;
				}

				$wrapperLast = array_pop($wrappers);

				foreach($wrappers as $wrapper) {
					Diagnostic::fail('answers.step', [], $wrapper);
				}

				throw new \FailException('learning\Diagnostic::answers.step', [], $wrapperLast);

			});

		$l->property('callPhone')
			->addAfterCheck('empty', fn(?string $value): bool => $value !== NULL);

		$l->property('callSlot')
			->addAfterCheck('empty', fn(?string $value): bool => $value !== NULL);

	}

}
?>
