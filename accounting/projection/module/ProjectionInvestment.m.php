<?php
namespace projection;

abstract class ProjectionInvestmentElement extends \Element {

	use \FilterElement;

	private static ?ProjectionInvestmentModel $model = NULL;

	public static function getSelection(): array {
		return ProjectionInvestment::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ProjectionInvestmentModel {
		if(self::$model === NULL) {
			self::$model = new ProjectionInvestmentModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('ProjectionInvestment::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ProjectionInvestmentModel extends \ModuleModel {

	protected string $module = 'projection\ProjectionInvestment';
	protected string $package = 'projection';
	protected string $table = 'projectionProjectionInvestment';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'projection' => ['element32', 'projection\Projection', 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 50, 'cast' => 'string'],
			'amount' => ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => 0.01, 'max' => 99999999.99, 'cast' => 'float'],
			'month' => ['int8', 'min' => 1, 'max' => 12, 'cast' => 'int'],
			'vatRate' => ['decimal', 'digits' => 5, 'decimal' => 2, 'min' => 0, 'max' => 100, 'cast' => 'float'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'projection', 'name', 'amount', 'month', 'vatRate', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'projection' => 'projection\Projection',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['projection']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'createdAt' :
				return new \Sql('NOW()');

			case 'createdBy' :
				return \user\ConnectionLib::getOnline();

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function select(...$fields): ProjectionInvestmentModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ProjectionInvestmentModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ProjectionInvestmentModel {
		return $this->where('id', ...$data);
	}

	public function whereProjection(...$data): ProjectionInvestmentModel {
		return $this->where('projection', ...$data);
	}

	public function whereName(...$data): ProjectionInvestmentModel {
		return $this->where('name', ...$data);
	}

	public function whereAmount(...$data): ProjectionInvestmentModel {
		return $this->where('amount', ...$data);
	}

	public function whereMonth(...$data): ProjectionInvestmentModel {
		return $this->where('month', ...$data);
	}

	public function whereVatRate(...$data): ProjectionInvestmentModel {
		return $this->where('vatRate', ...$data);
	}

	public function whereCreatedAt(...$data): ProjectionInvestmentModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): ProjectionInvestmentModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class ProjectionInvestmentCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): ProjectionInvestment {

		$e = new ProjectionInvestment();

		if(empty($id)) {
			ProjectionInvestment::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = ProjectionInvestment::getSelection();
		}

		if(ProjectionInvestment::model()
			->select($properties)
			->whereId($id)
			->get($e) === FALSE) {
				$e->setGhost($id);
		}

		return $e;

	}

	public static function getByIds(mixed $ids, array $properties = [], mixed $sort = NULL, mixed $index = NULL): \Collection {

		if(empty($ids)) {
			return new \Collection();
		}

		if($properties === []) {
			$properties = ProjectionInvestment::getSelection();
		}

		if($sort !== NULL) {
			ProjectionInvestment::model()->sort($sort);
		}

		return ProjectionInvestment::model()
			->select($properties)
			->whereId('IN', $ids)
			->getCollection(NULL, NULL, $index);

	}

	public static function getCache(mixed $key, \Closure $callback): mixed {
		self::$cache[$key] ??= $callback();
		return self::$cache[$key];
	}

	public static function getAffected(): ?int {
		return self::$affected;
	}

	public static function getNewElement(array $properties = []): ProjectionInvestment {

		return new ProjectionInvestment($properties);

	}

	public static function create(ProjectionInvestment $e): void {

		ProjectionInvestment::model()->insert($e);

	}

	public static function update(ProjectionInvestment $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = ProjectionInvestment::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, ProjectionInvestment $e, array $properties): void {

		self::$affected = ProjectionInvestment::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(ProjectionInvestment $e): void {

		$e->expects(['id']);

		self::$affected = ProjectionInvestment::model()->delete($e);

	}

}


class ProjectionInvestmentPage extends \ModulePage {

	protected string $module = 'projection\ProjectionInvestment';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ProjectionInvestmentLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ProjectionInvestmentLib::getPropertiesUpdate()
		);
	}

}
?>