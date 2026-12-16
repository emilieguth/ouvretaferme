<?php
namespace quotation;

abstract class CommunityMailElement extends \Element {

	use \FilterElement;

	private static ?CommunityMailModel $model = NULL;

	const REQUEST = 'request';
	const REMINDER = 'reminder';
	const REPORT = 'report';
	const MESSAGE = 'message';

	public static function getSelection(): array {
		return CommunityMail::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): CommunityMailModel {
		if(self::$model === NULL) {
			self::$model = new CommunityMailModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('CommunityMail::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class CommunityMailModel extends \ModuleModel {

	protected string $module = 'quotation\CommunityMail';
	protected string $package = 'quotation';
	protected string $table = 'quotationCommunityMail';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'collect' => ['element32', 'quotation\Collect', 'null' => TRUE, 'cast' => 'element'],
			'type' => ['enum', [\quotation\CommunityMail::REQUEST, \quotation\CommunityMail::REMINDER, \quotation\CommunityMail::REPORT, \quotation\CommunityMail::MESSAGE], 'cast' => 'enum'],
			'email' => ['email', 'cast' => 'string'],
			'date' => ['date', 'null' => TRUE, 'cast' => 'string'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'createdBy' => ['element32', 'user\User', 'null' => TRUE, 'cast' => 'element'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'collect', 'type', 'email', 'date', 'createdAt', 'createdBy'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'collect' => 'quotation\Collect',
			'createdBy' => 'user\User',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['community', 'email', 'createdAt'],
			['collect'],
			['community', 'date']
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

	public function encode(string $property, $value) {

		switch($property) {

			case 'type' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): CommunityMailModel {
		return parent::select(...$fields);
	}

	public function where(...$data): CommunityMailModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): CommunityMailModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): CommunityMailModel {
		return $this->where('community', ...$data);
	}

	public function whereCollect(...$data): CommunityMailModel {
		return $this->where('collect', ...$data);
	}

	public function whereType(...$data): CommunityMailModel {
		return $this->where('type', ...$data);
	}

	public function whereEmail(...$data): CommunityMailModel {
		return $this->where('email', ...$data);
	}

	public function whereDate(...$data): CommunityMailModel {
		return $this->where('date', ...$data);
	}

	public function whereCreatedAt(...$data): CommunityMailModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereCreatedBy(...$data): CommunityMailModel {
		return $this->where('createdBy', ...$data);
	}


}


abstract class CommunityMailCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): CommunityMail {

		$e = new CommunityMail();

		if(empty($id)) {
			CommunityMail::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = CommunityMail::getSelection();
		}

		if(CommunityMail::model()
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
			$properties = CommunityMail::getSelection();
		}

		if($sort !== NULL) {
			CommunityMail::model()->sort($sort);
		}

		return CommunityMail::model()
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

	public static function getNewElement(array $properties = []): CommunityMail {

		return new CommunityMail($properties);

	}

	public static function create(CommunityMail $e): void {

		CommunityMail::model()->insert($e);

	}

	public static function update(CommunityMail $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = CommunityMail::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, CommunityMail $e, array $properties): void {

		self::$affected = CommunityMail::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(CommunityMail $e): void {

		$e->expects(['id']);

		self::$affected = CommunityMail::model()->delete($e);

	}

}


class CommunityMailPage extends \ModulePage {

	protected string $module = 'quotation\CommunityMail';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? CommunityMailLib::getPropertiesCreate(),
		   $propertiesUpdate ?? CommunityMailLib::getPropertiesUpdate()
		);
	}

}
?>