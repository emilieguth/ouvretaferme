<?php
namespace series;

class TimesheetUi {

	public function __construct() {

		\Asset::css('series', 'timesheet.css');
		\Asset::js('series', 'timesheet.js');

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Timesheet::model()->describer($property, [
			'date' => s("Jour de travail"),
		]);

		switch($property) {

			case 'timeAdd' :
				// `timeAdd` en heures, `NULL` pour deux cases vides. Les attributs du champ vont aux trois cases.
				$d->field = function(\util\FormUi $form, Timesheet $e) use($d) {

					if($e['timeAdd'] === NULL) {
						$hour = NULL;
						$minute = NULL;
					} else {
						$minutes = (int)round($e['timeAdd'] * 60);
						$hour = intdiv($minutes, 60);
						$minute = sprintf('%02d', $minutes % 60);
					}

					$h = '<div class="timesheet-time-field" data-sign="+">';

						$h .= $form->hidden('timeAdd', $e['timeAdd'], $d->attributes);

						$h .= '<div class="timesheet-time-field-value">';
							$h .= '<div class="timesheet-time-field-group">';
								$h .= $form->text('timeAddHour', $hour, ['placeholder' => '--', 'min' => 0, 'max' => 23, 'pattern' => '[0-9]{0,2}', 'class' => 'timesheet-time-field-input-hour'] + $d->attributes);
								$h .= '<div class="timesheet-time-field-hour">h</div>';
								$h .= $form->text('timeAddMinute', $minute, ['placeholder' => '--', 'min' => 0, 'max' => 59, 'pattern' => '[0-9]{0,2}'] + $d->attributes);
							$h .= '</div>';
						$h .= '</div>';

					$h .= '</div>';

					return $h;

				};
				break;

		}

		return $d;

	}

}
?>
