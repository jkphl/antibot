<?php

/**
 * Antibot
 *
 * @category   Jkphl
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 * @author     Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @copyright  Copyright © 2026 Joschi Kuphal <joschi@kuphal.net> / @jkphl
 * @license    http://opensource.org/licenses/MIT The MIT License (MIT)
 */

/***********************************************************************************
 *  The MIT License (MIT)
 *
 *  Copyright © 2026 Joschi Kuphal <joschi@kuphal.net>
 *
 *  Permission is hereby granted, free of charge, to any person obtaining a copy of
 *  this software and associated documentation files (the "Software"), to deal in
 *  the Software without restriction, including without limitation the rights to
 *  use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of
 *  the Software, and to permit persons to whom the Software is furnished to do so,
 *  subject to the following conditions:
 *
 *  The above copyright notice and this permission notice shall be included in all
 *  copies or substantial portions of the Software.
 *
 *  THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 *  IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS
 *  FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR
 *  COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER
 *  IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN
 *  CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
 ***********************************************************************************/

namespace Jkphl\Antibot\Tests\Ports;

use Jkphl\Antibot\Domain\Contract\ValidationResultInterface;
use Jkphl\Antibot\Infrastructure\Exceptions\ContentValidationException;
use Jkphl\Antibot\Ports\Contract\StopwordListInterface;
use Jkphl\Antibot\Ports\StopwordList\ArrayStopwordList;
use Jkphl\Antibot\Ports\Validators\ParameterStopwordValidator;
use Jkphl\Antibot\Tests\AbstractTestBase;

/**
 * Parameter Stopword Validator Test
 *
 * @package    Jkphl\Antibot
 * @subpackage Jkphl\Antibot\Tests\Ports
 */
class ParameterStopwordValidatorTest extends AbstractTestBase
{
    /**
     * Test that a message without stopwords passes
     */
    public function testNoStopword(): void
    {
        $this->assertTrue($this->validateMessage('Please call me back tomorrow', ['casino'])->isValid());
    }

    /**
     * Test that a message carrying a stopword is refused
     */
    public function testStopword(): void
    {
        $result = $this->validateMessage('Best Casino in town!', ['casino']);
        $this->assertSingleError(ContentValidationException::STOPWORD, $result);
        $this->assertStringContainsString('"casino"', $result->getErrors()[0]->getMessage());
    }

    /**
     * Test that a stopword is only matched as a whole word
     */
    public function testStopwordWithinAWord(): void
    {
        $this->assertTrue($this->validateMessage('Greetings from Sussex', ['sex'])->isValid());
    }

    /**
     * Test that an empty stopword list lets everything through
     */
    public function testEmptyList(): void
    {
        $this->assertTrue($this->validateMessage('Best casino in town', [])->isValid());
    }

    /**
     * Test that only the given parameters are checked
     */
    public function testOtherParameter(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterStopwordValidator(new ArrayStopwordList(['casino']), ['message']));
        $request = $this->createPostRequest(['subject' => 'Casino', 'message' => 'Hello']);

        $this->assertTrue($antibot->validate($request)->isValid());
    }

    /**
     * Test that a nested parameter is checked
     */
    public function testNestedParameter(): void
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterStopwordValidator(new ArrayStopwordList(['casino']), ['contact[message]']));
        $request = $this->createPostRequest(['contact' => ['message' => 'Casino']]);

        $this->assertSingleError(ContentValidationException::STOPWORD, $antibot->validate($request));
    }

    /**
     * Test that the list is not consulted as long as there is nothing to check
     */
    public function testListIsOnlyConsultedWhenNeeded(): void
    {
        $list = new class implements StopwordListInterface {
            public $calls = 0;

            public function getStopwords(): array
            {
                ++$this->calls;

                return ['casino'];
            }
        };

        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterStopwordValidator($list, ['message', 'subject']));
        $antibot->validate($this->createPostRequest(['name' => 'John']));
        $this->assertSame(0, $list->calls);

        $antibot->validate($this->createPostRequest(['message' => 'Hello', 'subject' => 'Hi']));
        $this->assertSame(1, $list->calls);
    }

    /**
     * Validate a message against a stopword list
     *
     * @param string $message     Message
     * @param string[] $stopwords Stopwords
     *
     * @return ValidationResultInterface Validation result
     */
    protected function validateMessage(string $message, array $stopwords): ValidationResultInterface
    {
        $antibot = $this->createAntibot();
        $antibot->addValidator(new ParameterStopwordValidator(new ArrayStopwordList($stopwords), ['message']));

        return $antibot->validate($this->createPostRequest(['message' => $message]));
    }
}
