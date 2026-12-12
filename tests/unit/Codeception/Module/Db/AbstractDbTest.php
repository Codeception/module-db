<?php

declare(strict_types=1);

use Codeception\Lib\Driver\Db;
use Codeception\Lib\ModuleContainer;
use Codeception\Stub;
use Codeception\Test\Unit;
use Codeception\TestInterface;
use PHPUnit\Framework\AssertionFailedError;

abstract class AbstractDbTest extends Unit
{
    protected ?\Codeception\Module\Db $module = null;

    abstract public function getConfig();

    abstract public function getPopulator();

    protected function _setUp()
    {
        $config = $this->getConfig();
        Db::create($config['dsn'], $config['user'], $config['password'])->cleanup();

        $container = Stub::make(ModuleContainer::class);
        $this->module = new \Codeception\Module\Db($container, $config);
        $this->module->_beforeSuite();
        $this->module->_before(Stub::makeEmpty(TestInterface::class));
        $this->assertTrue($this->module->_isPopulated());
    }

    protected function _tearDown()
    {
        $this->module->_resetConfig();
        $this->module->_after(Stub::makeEmpty(TestInterface::class));
    }

    public function testConnectionIsKeptForTheWholeSuite()
    {
        $testCase1 = Stub::makeEmpty(TestInterface::class);
        $testCase2 = Stub::makeEmpty(TestInterface::class);

        $this->module->_reconfigure(['reconnect' => false]);
        $this->module->_beforeSuite();

        // Simulate a test that runs
        $this->module->_before($testCase1);
        // Save these object instances IDs
        $driverAndConn1 = [
            $this->module->_getDriver(),
            $this->module->_getDbh()
        ];
        $this->module->_after($testCase1);

        // Simulate a second test that runs
        $this->module->_before($testCase2);

        $driverAndConn2 = [
            $this->module->_getDriver(),
            $this->module->_getDbh()
        ];
        $this->module->_after($testCase2);
        $this->assertSame($driverAndConn2, $driverAndConn1);

        $this->module->_afterSuite();
    }

    public function testSeeInDatabaseWithBinary()
    {
        if (
            $this instanceof MssqlSqlSrvDbTest
            || $this instanceof MssqlDblibDbTest
        ) {
            $this->markTestSkipped('Filter to binary field does not supported by SqlSrv driver');
        }

        $this->module->seeInDatabase('users', ['uuid' => hex2bin('11edc34b01d972fa9c1d0242ac120006')]);
    }

    public function testSeeInDatabaseWithNull()
    {
        $this->module->seeInDatabase('users', ['uuid' => null]);
    }

    public function testSeeInDatabase()
    {
        $this->module->seeInDatabase('users', ['name' => 'davert']);
    }

    public function testSeeInDatabaseFailureMessageContainsUnescapedUnicode()
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No matching records found for criteria {"name":"Юзер"} in table users');

        $this->module->seeInDatabase('users', ['name' => 'Юзер']);
    }

    public function testCountInDatabaseFailureMessageContainsUnescapedUnicode()
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('for criteria {"name":"Юзер"} in table users');

        $this->module->seeNumRecords(1, 'users', ['name' => 'Юзер']);
    }

    public function testCountInDatabase()
    {
        $this->module->seeNumRecords(1, 'users', ['name' => 'davert']);
        $this->module->seeNumRecords(0, 'users', ['name' => 'davert', 'email' => 'xxx@yyy.zz']);
        $this->module->seeNumRecords(0, 'users', ['name' => 'user1']);
    }

    public function testCountInDatabaseWithBinary()
    {
        if (
            $this instanceof MssqlSqlSrvDbTest
            || $this instanceof MssqlDblibDbTest
        ) {
            $this->markTestSkipped('Filter to binary field does not supported by SqlSrv driver');
        }

        $this->module->seeNumRecords(1, 'users', ['uuid' => hex2bin('11edc34b01d972fa9c1d0242ac120006')]);
    }

    public function testDontSeeInDatabase()
    {
        $this->module->dontSeeInDatabase('users', ['name' => 'user1']);
    }

    public function testDontSeeInDatabaseWithBinary()
    {
        if (
            $this instanceof MssqlSqlSrvDbTest
            || $this instanceof MssqlDblibDbTest
        ) {
            $this->markTestSkipped('Filter to binary field does not supported by SqlSrv driver');
        }

        $this->module->dontSeeInDatabase('users', ['uuid' => hex2bin('ffffffffffffffffffffffffffffffff')]);
    }

    public function testDontSeeInDatabaseWithEmptyTable()
    {
        $this->module->dontSeeInDatabase('empty_table');
    }

    public function testCleanupDatabase()
    {
        $this->module->seeInDatabase('users', ['name' => 'davert']);
        $this->module->_cleanup();

        // Since table does not exist it should fail
        // TODO: Catch this exception at the driver level and re-throw a general one
        // just for "table not found" across all the drivers
        $this->expectException(PDOException::class);

        $this->module->dontSeeInDatabase('users', ['name' => 'davert']);
    }

    public function testHaveAndSeeInDatabase()
    {
        $userId = $this->module->haveInDatabase('users', ['name' => 'john', 'email' => 'john@jon.com']);
        $this->module->haveInDatabase('groups', ['name' => 'john', 'enabled' => false]);
        $this->assertIsInt($userId);
        $this->module->seeInDatabase('users', ['name' => 'john', 'email' => 'john@jon.com']);
        $this->module->dontSeeInDatabase('users', ['name' => 'john', 'email' => null]);
        $this->module->_after(Stub::makeEmpty(TestInterface::class));

        $this->module->_before(Stub::makeEmpty(TestInterface::class));
        $this->module->dontSeeInDatabase('users', ['name' => 'john']);
    }

    public function testHaveInDatabaseWithCompositePrimaryKey()
    {
        $insertQuery = 'INSERT INTO composite_pk (group_id, id, status) VALUES (?, ?, ?)';
        //this test checks that module does not delete columns by partial primary key
        $this->module->_getDriver()->executeQuery($insertQuery, [1, 2, 'test']);
        $this->module->_getDriver()->executeQuery($insertQuery, [2, 1, 'test2']);

        $testData = ['id' => 2, 'group_id' => 2, 'status' => 'test3'];
        $this->module->haveInDatabase('composite_pk', $testData);
        $this->module->seeInDatabase('composite_pk', $testData);
        $this->module->_reconfigure(['cleanup' => false]);
        $this->module->_after(Stub::makeEmpty(TestInterface::class));

        $this->module->_before(Stub::makeEmpty(TestInterface::class));
        $this->module->dontSeeInDatabase('composite_pk', $testData);
        $this->module->seeInDatabase('composite_pk', ['group_id' => 1, 'id' => 2, 'status' => 'test']);
        $this->module->seeInDatabase('composite_pk', ['group_id' => 2, 'id' => 1, 'status' => 'test2']);
    }

    public function testHaveInDatabaseWithoutPrimaryKey()
    {
        $testData = ['status' => 'test'];
        $this->module->haveInDatabase('no_pk', $testData);
        $this->module->seeInDatabase('no_pk', $testData);
        $this->module->_after(Stub::makeEmpty(TestInterface::class));

        $this->module->_before(Stub::makeEmpty(TestInterface::class));
        $this->module->dontSeeInDatabase('no_pk', $testData);
    }

    public function testGrabFromDatabase()
    {
        $email = $this->module->grabFromDatabase('users', 'email', ['name' => 'davert']);
        $this->assertSame('davert@mail.ua', $email);
    }

    public function testGrabNumRecords()
    {
        $num = $this->module->grabNumRecords('users', ['name' => 'davert']);
        $this->assertSame($num, 1);
        $num = $this->module->grabNumRecords('users', ['name' => 'davert', 'email' => 'xxx@yyy.zz']);
        $this->assertSame($num, 0);
        $num = $this->module->grabNumRecords('users', ['name' => 'user1']);
        $this->assertSame($num, 0);
    }

    public function testLoadWithPopulator()
    {
        $this->module->_cleanup();
        $this->assertFalse($this->module->_isPopulated());
        try {
            $this->module->seeInDatabase('users', ['name' => 'davert']);
        } catch (PDOException $pdoException) {
            // No table was found...
        }

        $this->module->_reconfigure(
            [
                'populate'  => true,
                'populator' => $this->getPopulator(),
                'cleanup'   => true,
            ]
        );
        $this->module->_loadDump(null, $this->getConfig());
        $this->assertTrue($this->module->_isPopulated());
        $this->module->seeInDatabase('users', ['name' => 'davert']);
    }

    public function testUpdateInDatabase()
    {
        $this->module->seeInDatabase('users', ['name' => 'davert']);
        $this->module->dontSeeInDatabase('users', ['name' => 'user1']);

        $this->module->updateInDatabase('users', ['name' => 'user1'], ['name' => 'davert']);

        $this->module->dontSeeInDatabase('users', ['name' => 'davert']);
        $this->module->seeInDatabase('users', ['name' => 'user1']);

        $this->module->updateInDatabase('users', ['name' => 'davert'], ['name' => 'user1']);
    }

    public function testInsertInDatabase()
    {
        $testData = ['status' => 'test'];
        $this->module->_insertInDatabase('no_pk', $testData);
        $this->module->seeInDatabase('no_pk', $testData);
        $this->module->_reconfigure(['cleanup' => false]);
        $this->module->_after(Stub::makeEmpty(TestInterface::class));

        $this->module->_before(Stub::makeEmpty(TestInterface::class));
        $this->module->seeInDatabase('no_pk', $testData);
    }
}
