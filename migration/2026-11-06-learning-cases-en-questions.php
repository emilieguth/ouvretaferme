<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une formation est recopiée quand elle porte au moins autant de questions `check`, supprimées comprises,
	 * que de cases : le type n'existe qu'à partir de ce script, donc une question de ce type sur la formation
	 * vient de la recopie ou a été ajoutée après elle. Une question renommée ou supprimée depuis ne fait pas
	 * recopier sa case une seconde fois.
	 *
	 * Seule la base commune porte des cases : la démonstration ne copie aucune table de `learning`
	 * (`DemoLib`), elle ne reçoit que le type.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(str_contains(\data\SchemaLib::getColumnType($base, 'learningEnrollmentQuestion', 'type'), "'check'") === FALSE) {
				return FALSE;
			}
		}

		return $this->getCoursesMissing() === [];

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(str_contains(\data\SchemaLib::getColumnType($base, 'learningEnrollmentQuestion', 'type'), "'check'")) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningEnrollmentQuestion MODIFY type ENUM(\'text\',\'date\',\'single\',\'multiple\',\'yes-no\',\'check\') NOT NULL');

		}

		$cCourse = \learning\Course::model()
			->select(['id', 'name', 'community', 'createdBy'])
			->whereId('IN', $this->getCoursesMissing())
			->getCollection(index: 'id');

		foreach($cCourse as $eCourse) {

			$cRequirement = \learning\Requirement::model()
				->select(['id', 'label'])
				->whereCourse($eCourse)
				->sort(['id' => SORT_ASC])
				->getCollection();

			// Les cases déjà recopiées par un passage interrompu sont les premières, dans l'ordre des id.
			$copied = $this->countChecks($eCourse);

			$position = 0;

			foreach($cRequirement as $eRequirement) {

				if($position++ < $copied) {
					continue;
				}

				$eEnrollmentQuestion = new \learning\EnrollmentQuestion([
					'community' => $eCourse['community'],
					'course' => $eCourse,
					'status' => \learning\EnrollmentQuestion::ACTIVE,
					'createdBy' => $eCourse['createdBy'],
				]);

				$fw = new \FailWatch();

				$eEnrollmentQuestion->build(['label', 'type', 'required'], [
					'label' => $eRequirement['label'],
					'type' => \learning\EnrollmentQuestion::CHECK,
					'required' => TRUE,
				], new \PropertyList('create'));

				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Formation '.$eCourse['id'].' : la case '.$eRequirement['id'].' ne se recopie pas ('.$fw->getLast().')'));

				\learning\EnrollmentQuestionLib::create($eEnrollmentQuestion);

			}

			echo 'Formation '.$eCourse['id'].' : '.$cRequirement->count().' case(s), '.$this->countChecks($eCourse).' question(s) check'."\n";

		}

		echo 'Concordance : '.(($this->getCoursesMissing() === []) ? 'OK' : 'KO sur '.implode(', ', $this->getCoursesMissing()))."\n";

	}

	/**
	 * Les formations qui portent moins de questions `check` que de cases. Une formation supprimée
	 * après la recopie laisse ses cases dans la table, que plus rien n'écrit jusqu'à son `DROP` : elle
	 * n'a plus rien à recopier.
	 *
	 * @return int[]
	 */
	private function getCoursesMissing(): array {

		$cRequirement = \learning\Requirement::model()
			->select(['course', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereCourse('IN', new \learning\CourseModel()->select('id')->getSql())
			->group('course')
			->getCollection();

		$missing = [];

		foreach($cRequirement as $eRequirement) {
			if($this->countChecks($eRequirement['course']) < $eRequirement['count']) {
				$missing[] = $eRequirement['course']['id'];
			}
		}

		return $missing;

	}

	private function countChecks(\learning\Course $eCourse): int {

		return \learning\EnrollmentQuestion::model()
			->whereCourse($eCourse)
			->whereType(\learning\EnrollmentQuestion::CHECK)
			->count();

	}

};
?>
