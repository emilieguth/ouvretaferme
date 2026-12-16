<?php
namespace main;

class CsvLib {

	use \Notifiable;

	/**
	 * Les listes de colonnes CSV qu'une leçon d'aide rend par `{{colonnes:<clé>}}` (`LearningObserverLib`).
	 * `main` ne nomme pas les packages qui les tiennent : chacun répond à `getDataLists` par
	 * `<clé> => [<argument>, …]`, les arguments que la méthode de son
	 * `CsvUi` attend pour rendre la liste (`CsvUi::getDataLists()`).
	 *
	 * Plusieurs de ces packages sont fermés (selling, amap, la comptabilité) : l'événement n'est émis
	 * qu'avec l'application comptable, et la version publique n'a aucune liste.
	 */
	public static function getDataLists(): array {

		if(\structure\StructureSetting::hasAccountingApp() === FALSE) {
			return [];
		}

		$dataLists = [];

		foreach(self::notify('getDataLists') as $dataListsByPackage) {

			foreach($dataListsByPackage as $key => $arguments) {

				if(array_key_exists($key, $dataLists)) {
					throw new \Exception('Data list '.$key.' is declared twice');
				}

				$dataLists[$key] = $arguments;

			}

		}

		return $dataLists;

	}

	/**
	 * Ce que le rendu de `{{colonnes:<clé>}}` lit dans une leçon (`LessonLib::fillContent()`) : les
	 * arguments de chaque liste, là seulement où la balise vaut, sinon aucun.
	 */
	public static function fillLesson(\learning\Lesson $eLesson): void {

		$eLesson->expects(['placeholdersAccepted']);

		$eLesson['dataLists'] = in_array('colonnes', $eLesson['placeholdersAccepted'], TRUE) ? self::getDataLists() : [];

	}

	/**
	 * `{{colonnes:<clé>}}`, seul dans son paragraphe, sans forme neutre, sur une clé de
	 * `getDataLists()`, et jamais dans un titre : un tableau remplace tout le paragraphe.
	 */
	public static function checkPlaceholder(?string $argument, ?string $neutral, bool $isTitle, bool $alone): ?string {

		if(
			$isTitle or
			$alone === FALSE or
			$neutral !== NULL or
			$argument === NULL or
			array_key_exists($argument, self::getDataLists()) === FALSE
		) {
			return 'main\Placeholder::columns';
		}

		return NULL;

	}

	public static function upload(string $key, \Closure $callback): bool {

		$upload = \Upload::get('csv');

		if($upload->isTooBig()) {
			\Fail::log('csvSize');
			return FALSE;
		}

		if($upload->ok() === FALSE) {
			return FALSE;
		}

		// Vérification de la taille (max 1 Mo)
		if($upload->size > 1024 * 1024) {
			\Fail::log('csvSize');
			return FALSE;
		}

		$file = $upload->getPath();
		$content = $upload->getContent();

		$encoding = mb_detect_encoding($content, ['UTF-8', 'UTF-16', 'ISO-8859-1']);
		$content = ltrim($content, "\xEF\xBB\xBF");

		if(in_array($encoding, ['UTF-16', 'ISO-8859-1'])) {
			$content = iconv($encoding, 'UTF-8', $content);
		}

		$content = trim($content);

		file_put_contents($file, $content);

		$delimiter = self::detectDelimiter($file);
		$csv = \util\CsvLib::parseCsv($file, $delimiter);

		if($csv === []) {
			\Fail::log('main\csvSource');
			return FALSE;
		}

		$output = $callback($csv);

		if($output === NULL) {
			return FALSE;
		}

		\Cache::redis()->set($key, $output);

		return TRUE;

	}

	public static function detectDelimiter($csvFile) {

		$delimiters = [";" => 0, "," => 0, "\t" => 0, "|" => 0];

		$handle = fopen($csvFile, "r");
		$firstLine = fgets($handle);
		fclose($handle);
		foreach($delimiters as $delimiter => &$count) {
		  $count = count(str_getcsv($firstLine, $delimiter, escape: ''));
		}
		return array_search(max($delimiters), $delimiters);

	}

	public static function checkDateField(mixed &$value, string $error): ?string {

		if(
			$value !== NULL and
			\Filter::check('date', $value) === FALSE
		) {
			return $error;
		} else {
			return NULL;
		}

	}

	public static function formatFloat(mixed $value, int $precision = 2): ?float {

		return round((float)str_replace(',', '.', $value), $precision);

	}

	/**
	 * Une date du jour au format de la base, quel que soit le séparateur que le tableur a produit.
	 *
	 * Les trois séparateurs se rencontrent dans les fichiers réels, et la même colonne peut passer
	 * de l'un à l'autre d'un export à l'autre ; le zéro de tête manque dès que la date a été tapée
	 * à la main. Le motif exige en revanche le même séparateur des deux côtés.
	 *
	 * Une valeur non reconnue ressort telle quelle, y compris AAAA-MM-JJ qui est déjà au bon
	 * format : c'est build() qui tranche ensuite, et son refus nomme la colonne. Passer par
	 * strtotime() datait au contraire du 1er janvier 1970 tout ce qu'il ne savait pas lire, sans
	 * rien signaler.
	 */
	public static function formatDateField(mixed $value): ?string {

		if(
			$value !== NULL and
			preg_match('/^([0-9]{1,2})([\/.-])([0-9]{1,2})\2([0-9]{4})$/', $value, $results)
		) {
			return sprintf('%s-%02d-%02d', $results[4], $results[3], $results[1]);
		} else {
			return $value;
		}

	}

}
?>
