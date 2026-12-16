<?php
namespace company;

class PlanLib extends PlanCrud {

	public static function getLastByType(string $type): Plan {

		$callback = fn() => Plan::model()
			->select(Plan::getSelection())
			->whereType($type)
			->sort(['year' => SORT_DESC])
			->get();

		$ePlan = self::getCache($type, $callback);

		return $ePlan;

	}

}
