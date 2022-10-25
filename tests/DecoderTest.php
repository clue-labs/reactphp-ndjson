<?php

namespace Clue\Tests\React\NDJson;

use Clue\React\NDJson\Decoder;
use React\Stream\ThroughStream;

class DecoderTest extends TestCase
{
    private $input;
    private $decoder;

    /**
     * @before
     * @return void
     */
    public function setUpDecoder()
    {
        $this->input = new ThroughStream();
        $this->decoder = new Decoder($this->input);
    }

    /** @return void */
    public function testEmitDataArrayWillForward()
    {
        $this->decoder->on('data', $this->expectCallableOnceWith(array(1, 2)));

        $this->input->emit('data', array("[1, 2]\n"));
    }

    /** @return void */
    public function testEmitDataStringWillForward()
    {
        $this->decoder->on('data', $this->expectCallableOnceWith('hello'));

        $this->input->emit('data', array("\"hello\"\n"));
    }

    /** @return void */
    public function testEmitDataNullWillForward()
    {
        $this->decoder->on('data', $this->expectCallableOnceWith(null));

        $this->input->emit('data', array("null\n"));
    }

    /** @return void */
    public function testEmitDataNullWithoutNewlineWillNotForward()
    {
        $this->decoder->on('data', $this->expectCallableNever());

        $this->input->emit('data', array("null"));
    }

    /** @return void */
    public function testEmitDataNullInMultipleChunksWillForward()
    {
        $this->decoder->on('data', $this->expectCallableOnceWith(null));

        $this->input->emit('data', array("nu"));
        $this->input->emit('data', array("ll"));
        $this->input->emit('data', array("\n"));
    }

    /** @return void */
    public function testEmitDataBigIntOptionWillForwardAsString()
    {
        if (!defined('JSON_BIGINT_AS_STRING')) {
            $this->markTestSkipped('Const JSON_BIGINT_AS_STRING only available in PHP 5.4+');
        }
        $this->decoder = new Decoder($this->input, false, 512, JSON_BIGINT_AS_STRING);
        $this->decoder->on('data', $this->expectCallableOnceWith($this->identicalTo('999888777666555444333222111000')));

        $this->input->emit('data', array("999888777666555444333222111000\n"));
    }

    /** @return void */
    public function testEmitDataWithInvalidTypeWillForwardErrorWithUnexpectedValueException()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableOnceWith($this->isInstanceOf('UnexpectedValueException')));

        $this->input->emit('data', array(false));
    }

    /** @return void */
    public function testEmitDataErrorWillForwardError()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $error = null;
        $this->decoder->on('error', function ($e) use (&$error) {
            $error = $e;
        });
        $this->decoder->on('error', $this->expectCallableOnce());

        $this->input->emit('data', array("invalid\n"));

        $this->assertInstanceOf('RuntimeException', $error);
        $this->assertContainsString('Syntax error', $error->getMessage());
        $this->assertEquals(JSON_ERROR_SYNTAX, $error->getCode());
    }

    /** @return void */
    public function testEmitDataErrorWillForwardErrorAlsoWhenCreatedWithThrowOnError()
    {
        if (!defined('JSON_THROW_ON_ERROR')) {
            $this->markTestSkipped('Const JSON_THROW_ON_ERROR only available in PHP 7.3+');
        }

        $this->input = new ThroughStream();
        $this->decoder = new Decoder($this->input, false, 512, JSON_THROW_ON_ERROR);

        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableOnce());

        $this->input->emit('data', array("invalid\n"));
    }

    /** @return void */
    public function testEmitDataOverflowWillForwardError()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableOnce());

        $this->input->emit('data', array("\"" . str_repeat(".", 40000)));
        $this->input->emit('data', array(str_repeat(".", 40000) . "\"\n"));
    }

    /** @return void */
    public function testEmitDataWithExactLimitWillForward()
    {
        $this->decoder = new Decoder($this->input, false, 512, 0, 4);

        $this->decoder->on('data', $this->expectCallableOnceWith(null));
        $this->decoder->on('error', $this->expectCallableNever());

        $this->input->emit('data', array("null\n"));
    }

    /** @return void */
    public function testEmitDataOverflowBehindExactLimitWillForwardError()
    {
        $this->decoder = new Decoder($this->input, false, 512, 0, 3);

        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableOnce());

        $this->input->emit('data', array("null"));
    }

    /** @return void */
    public function testEmitDataErrorWithoutNewlineWillNotForward()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableNever());

        $this->input->emit('data', array("invalid"));
    }

    /** @return void */
    public function testEmitDataErrorInMultipleChunksWillForwardError()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableOnce());

        $this->input->emit('data', array("inval"));
        $this->input->emit('data', array("id\n"));
    }

    /** @return void */
    public function testEmitEndWillForwardEnd()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('end', $this->expectCallableOnce());

        $this->input->emit('end');
    }

    /** @return void */
    public function testEmitDataNullWithoutNewlineWillForwardOnEnd()
    {
        $this->decoder->on('data', $this->expectCallableOnceWith(null));
        $this->decoder->on('end', $this->expectCallableOnce());

        $this->input->emit('data', array("null"));
        $this->input->emit('end');
    }

    /** @return void */
    public function testEmitDataErrorWithoutNewlineWillForwardErrorOnEnd()
    {
        $this->decoder->on('data', $this->expectCallableNever());
        $this->decoder->on('error', $this->expectCallableOnce());
        $this->decoder->on('end', $this->expectCallableNever());

        $this->input->emit('data', array("invalid"));
        $this->input->emit('end');
    }

    /** @return void */
    public function testClosingInputWillCloseDecoder()
    {
        $this->decoder->on('close', $this->expectCallableOnce());

        $this->assertTrue($this->decoder->isReadable());

        $this->input->close();

        $this->assertFalse($this->decoder->isReadable());
    }

    /** @return void */
    public function testClosingInputWillRemoveAllDataListeners()
    {
        $this->input->close();

        $this->assertEquals(array(), $this->input->listeners('data'));
        $this->assertEquals(array(), $this->decoder->listeners('data'));
    }

    /** @return void */
    public function testClosingDecoderWillCloseInput()
    {
        $this->input->on('close', $this->expectCallableOnce());
        $this->decoder->on('close', $this->expectCallableOnce());

        $this->assertTrue($this->decoder->isReadable());

        $this->decoder->close();

        $this->assertFalse($this->decoder->isReadable());
    }

    /** @return void */
    public function testClosingDecoderWillRemoveAllDataListeners()
    {
        $this->decoder->close();

        $this->assertEquals(array(), $this->input->listeners('data'));
        $this->assertEquals(array(), $this->decoder->listeners('data'));
    }

    /** @return void */
    public function testClosingDecoderDuringFinalDataEventFromEndWillNotEmitEnd()
    {
        $this->decoder->on('data', $this->expectCallableOnceWith(null));
        $this->decoder->on('data', array($this->decoder, 'close'));

        $this->decoder->on('end', $this->expectCallableNever());

        $this->input->emit('data', array("null"));
        $this->input->emit('end');
    }

    /** @return void */
    public function testUnreadableInputWillResultInUnreadableDecoder()
    {
        $this->input->close();
        $this->decoder = new Decoder($this->input);

        $this->assertFalse($this->decoder->isReadable());
    }

    /** @return void */
    public function testUnreadableInputWillNotAddAnyEventListeners()
    {
        $this->input->close();
        $this->decoder = new Decoder($this->input);

        $this->assertEquals(array(), $this->input->listeners('data'));
        $this->assertEquals(array(), $this->decoder->listeners('data'));
    }

    /** @return void */
    public function testEmitErrorEventWillForwardAndClose()
    {
        $this->decoder->on('error', $this->expectCallableOnce());
        $this->decoder->on('close', $this->expectCallableOnce());

        $this->input->emit('error', array(new \RuntimeException()));
    }

    /** @return void */
    public function testPipeReturnsDestStream()
    {
        $dest = $this->getMockBuilder('React\Stream\WritableStreamInterface')->getMock();

        $ret = $this->decoder->pipe($dest);

        $this->assertSame($dest, $ret);
    }

    /** @return void */
    public function testForwardPauseToInput()
    {
        $this->input = $this->getMockBuilder('React\Stream\ReadableStreamInterface')->getMock();
        $this->input->expects($this->once())->method('pause');

        $this->decoder = new Decoder($this->input);
        $this->decoder->pause();
    }

    /** @return void */
    public function testForwardResumeToInput()
    {
        $this->input = $this->getMockBuilder('React\Stream\ReadableStreamInterface')->getMock();
        $this->input->expects($this->once())->method('resume');

        $this->decoder = new Decoder($this->input);
        $this->decoder->resume();
    }
}
