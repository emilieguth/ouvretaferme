<?php
/**
 * Des balises déclarées par des packages qui n'existent pas, comme un package fermé déclare les
 * siennes : le moteur (`\learning\PlaceholderLib`) ne les connaît que par l'événement
 * `getPlaceholders`, auquel le test inscrit ces observateurs seuls, le temps de son cas. Aucun des
 * deux n'entre dans `\Package::getList()` ni dans la production. Ce fichier est chargé par
 * `require_once` depuis `Placeholder.t.php`, le lanceur ne prenant que les `.t.php`.
 *
 * - `valeur` vaut dans les formations de l'équipe, exige un argument et refuse le titre ;
 * - `reseau` vaut dans les formations du réseau `NETWORK`, sans rien exiger, et l'éditeur le propose
 *   nu et avec l'argument `nord` ; `valeur`, sans `arguments`, ne l'est pas.
 *
 * Le rendu de ces deux noms (`\learning\PlaceholderUi`), inscrit de même à `getPlaceholderRenderers` :
 *
 * - `valeur` rend son argument en gras, suivi de sa forme neutre, où peut s'écrire un autre `valeur` ;
 *   sans argument, ou avec l'argument `garde`, il reste tel qu'écrit ;
 * - `reseau` remplace son paragraphe : par un bloc avec l'argument `nord`, par un paragraphe de même
 *   balise avec l'argument `sud`, par rien sans argument, et l'argument `garde` le laisse tel qu'écrit.
 *
 * `placeholderTwin` déclare `valeur` une seconde fois.
 */
namespace placeholderFixture {

	class LearningObserverLib {

		const NETWORK = 123;

		public static function getPlaceholders(): array {

			return [
				'valeur' => [
					'accepts' => fn(\learning\Course $eCourse): bool => $eCourse->isTeam(),
					'check' => function(?string $argument, ?string $neutral, bool $isTitle, bool $alone): ?string {

						if($isTitle) {
							return 'placeholderFixture\Placeholder::title';
						}

						if($argument === NULL) {
							return 'placeholderFixture\Placeholder::argument';
						}

						return NULL;

					},
				],
				'reseau' => [
					'accepts' => fn(\learning\Course $eCourse): bool => ($eCourse->isTeam() === FALSE and $eCourse['community']['id'] === self::NETWORK),
					'check' => fn(?string $argument, ?string $neutral, bool $isTitle, bool $alone): ?string => ($alone ? NULL : 'placeholderFixture\Placeholder::alone'),
					'arguments' => fn(): array => [NULL, 'nord'],
				],
			];

		}

	}

	class LearningObserverUi {

		public static function getPlaceholderRenderers(): array {

			return [
				'valeur' => [
					'paragraph' => FALSE,
					'nested' => ['valeur'],
					'render' => fn(\learning\Lesson $eLesson, ?string $argument, ?string $neutral): ?string => match($argument) {
						NULL, 'garde' => NULL,
						default => '<b>'.encode($argument).'</b>'.$neutral,
					},
				],
				'reseau' => [
					'paragraph' => TRUE,
					'nested' => [],
					'render' => fn(\learning\Lesson $eLesson, ?string $argument, ?string $neutral, string $paragraph): ?string => match($argument) {
						'nord' => '<div class="nord">Nord</div>',
						'sud' => $paragraph.'Sud</p>',
						'garde' => NULL,
						NULL => '',
					},
				],
			];

		}

	}

}

namespace placeholderTwin {

	class LearningObserverLib {

		public static function getPlaceholders(): array {

			return [
				'valeur' => [
					'accepts' => fn(\learning\Course $eCourse): bool => TRUE,
					'check' => fn(?string $argument, ?string $neutral, bool $isTitle, bool $alone): ?string => NULL,
				],
			];

		}

	}

}
?>
