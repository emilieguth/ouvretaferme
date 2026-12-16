<?php
namespace quotation;

abstract class ResponseElement extends \Element {

	use \FilterElement;

	private static ?ResponseModel $model = NULL;

	const YES = 'yes';
	const NO = 'no';

	const ACTIVE = 'active';
	const INACTIVE = 'inactive';

	public static function getSelection(): array {
		return Response::model()->getProperties();
	}

	public static function resetModel(): void {
		self::$model = NULL;
	}

	public static function model(): ResponseModel {
		if(self::$model === NULL) {
			self::$model = new ResponseModel();
		}
		return self::$model;
	}

	public static function fail(string|\FailException $failName, array $arguments = [], ?string $wrapper = NULL): bool {
		return \Fail::log('Response::'.$failName, $arguments, $wrapper);
	}

	public static function getValidator(string $property): \PropertyValidator {
		return new \PropertyValidator(
			self::model(),
			$property,
		);
	}

}


class ResponseModel extends \ModuleModel {

	protected string $module = 'quotation\Response';
	protected string $package = 'quotation';
	protected string $table = 'quotationResponse';

	public function __construct() {

		parent::__construct();

		$this->properties = array_merge($this->properties, [
			'id' => ['serial32', 'cast' => 'int'],
			'community' => ['element32', 'structure\Structure', 'cast' => 'element'],
			'invitation' => ['element32', 'quotation\Invitation', 'null' => TRUE, 'unique' => TRUE, 'cast' => 'element'],
			'name' => ['text8', 'min' => 1, 'max' => 100, 'collate' => 'general', 'cast' => 'string'],
			'email' => ['email', 'cast' => 'string'],
			'legalPostcode' => ['text8', 'min' => 1, 'max' => NULL, 'cast' => 'string'],
			'legalCountry' => ['element32', 'user\Country', 'null' => TRUE, 'cast' => 'element'],
			'organic' => ['enum', [\quotation\Response::YES, \quotation\Response::NO], 'null' => TRUE, 'cast' => 'enum'],
			'token' => ['textFixed', 'min' => 30, 'max' => 30, 'charset' => 'ascii', 'unique' => TRUE, 'cast' => 'string'],
			'status' => ['enum', [\quotation\Response::ACTIVE, \quotation\Response::INACTIVE], 'cast' => 'enum'],
			'createdAt' => ['datetime', 'cast' => 'string'],
			'updatedAt' => ['datetime', 'null' => TRUE, 'cast' => 'string'],
		]);

		$this->propertiesList = array_merge($this->propertiesList, [
			'id', 'community', 'invitation', 'name', 'email', 'legalPostcode', 'legalCountry', 'organic', 'token', 'status', 'createdAt', 'updatedAt'
		]);

		$this->propertiesToModule += [
			'community' => 'structure\Structure',
			'invitation' => 'quotation\Invitation',
			'legalCountry' => 'user\Country',
		];

		$this->indexConstraints = array_merge($this->indexConstraints, [
			['community', 'createdAt']
		]);

		$this->uniqueConstraints = array_merge($this->uniqueConstraints, [
			['token'],
			['invitation']
		]);

	}

	public function getDefaultValue(string $property) {

		switch($property) {

			case 'status' :
				return Response::ACTIVE;

			case 'createdAt' :
				return new \Sql('NOW()');

			default :
				return parent::getDefaultValue($property);

		}

	}

	public function encode(string $property, $value) {

		switch($property) {

			case 'organic' :
				return ($value === NULL) ? NULL : (string)$value;

			case 'status' :
				return ($value === NULL) ? NULL : (string)$value;

			default :
				return parent::encode($property, $value);

		}

	}

	public function select(...$fields): ResponseModel {
		return parent::select(...$fields);
	}

	public function where(...$data): ResponseModel {
		return parent::where(...$data);
	}

	public function whereId(...$data): ResponseModel {
		return $this->where('id', ...$data);
	}

	public function whereCommunity(...$data): ResponseModel {
		return $this->where('community', ...$data);
	}

	public function whereInvitation(...$data): ResponseModel {
		return $this->where('invitation', ...$data);
	}

	public function whereName(...$data): ResponseModel {
		return $this->where('name', ...$data);
	}

	public function whereEmail(...$data): ResponseModel {
		return $this->where('email', ...$data);
	}

	public function whereLegalPostcode(...$data): ResponseModel {
		return $this->where('legalPostcode', ...$data);
	}

	public function whereLegalCountry(...$data): ResponseModel {
		return $this->where('legalCountry', ...$data);
	}

	public function whereOrganic(...$data): ResponseModel {
		return $this->where('organic', ...$data);
	}

	public function whereToken(...$data): ResponseModel {
		return $this->where('token', ...$data);
	}

	public function whereStatus(...$data): ResponseModel {
		return $this->where('status', ...$data);
	}

	public function whereCreatedAt(...$data): ResponseModel {
		return $this->where('createdAt', ...$data);
	}

	public function whereUpdatedAt(...$data): ResponseModel {
		return $this->where('updatedAt', ...$data);
	}


}


abstract class ResponseCrud extends \ModuleCrud {

 private static array $cache = [];
 private static ?int $affected = NULL;

	public static function getById(mixed $id, array $properties = []): Response {

		$e = new Response();

		if(empty($id)) {
			Response::model()->reset();
			return $e;
		}

		if($properties === []) {
			$properties = Response::getSelection();
		}

		if(Response::model()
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
			$properties = Response::getSelection();
		}

		if($sort !== NULL) {
			Response::model()->sort($sort);
		}

		return Response::model()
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

	public static function getNewElement(array $properties = []): Response {

		return new Response($properties);

	}

	public static function create(Response $e): void {

		Response::model()->insert($e);

	}

	public static function update(Response $e, array $properties): void {

		$e->expects(['id']);

		self::$affected = Response::model()
			->select($properties)
			->update($e);

	}

	public static function updateCollection(\Collection $c, Response $e, array $properties): void {

		self::$affected = Response::model()
			->select($properties)
			->whereId('IN', $c)
			->update($e->extracts($properties));

	}

	public static function delete(Response $e): void {

		$e->expects(['id']);

		self::$affected = Response::model()->delete($e);

	}

}


class ResponsePage extends \ModulePage {

	protected string $module = 'quotation\Response';

	public function __construct(
	   ?\Closure $start = NULL,
	   \Closure|array|null $propertiesCreate = NULL,
	   \Closure|array|null $propertiesUpdate = NULL
	) {
		parent::__construct(
		   $start,
		   $propertiesCreate ?? ResponseLib::getPropertiesCreate(),
		   $propertiesUpdate ?? ResponseLib::getPropertiesUpdate()
		);
	}

}
?>