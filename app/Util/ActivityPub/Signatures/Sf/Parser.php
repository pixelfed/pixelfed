<?php

namespace App\Util\ActivityPub\Signatures\Sf;

final class Parser
{
    private int $pos = 0;

    private int $len;

    private function __construct(private readonly string $input)
    {
        $this->len = strlen($input);
    }

    public static function dictionary(string $input): array
    {
        $parser = new self($input);
        $parser->skipSpaces();
        $result = $parser->parseDictionary();
        $parser->skipSpaces();
        $parser->assertEnd();

        return $result;
    }

    public static function item(string $input): Item
    {
        $parser = new self($input);
        $parser->skipSpaces();
        $result = $parser->parseItem();
        $parser->skipSpaces();
        $parser->assertEnd();

        return $result;
    }

    public static function innerList(string $input): InnerList
    {
        $parser = new self($input);
        $parser->skipSpaces();

        if ($parser->peek() !== '(') {
            throw new ParseException('Expected an inner list.');
        }

        $result = $parser->parseInnerList();
        $parser->skipSpaces();
        $parser->assertEnd();

        return $result;
    }

    private function parseDictionary(): array
    {
        $members = [];

        while (! $this->eof()) {
            $key = $this->parseKey();

            if ($this->peek() === '=') {
                $this->pos++;
                $members[$key] = $this->parseItemOrInnerList();
            } else {
                $members[$key] = new Item(true, $this->parseParameters());
            }

            $this->skipOws();

            if ($this->eof()) {
                return $members;
            }

            if ($this->peek() !== ',') {
                throw new ParseException('Expected a comma between dictionary members.');
            }

            $this->pos++;
            $this->skipOws();

            if ($this->eof()) {
                throw new ParseException('Trailing comma in dictionary.');
            }
        }

        return $members;
    }

    private function parseItemOrInnerList(): Item|InnerList
    {
        return $this->peek() === '(' ? $this->parseInnerList() : $this->parseItem();
    }

    private function parseInnerList(): InnerList
    {
        $this->pos++;
        $items = [];

        while (! $this->eof()) {
            $this->skipSpaces();

            if ($this->peek() === ')') {
                $this->pos++;

                return new InnerList($items, $this->parseParameters());
            }

            $items[] = $this->parseItem();
            $next = $this->peek();

            if ($next !== ' ' && $next !== ')') {
                throw new ParseException('Invalid inner list member separator.');
            }
        }

        throw new ParseException('Unterminated inner list.');
    }

    private function parseItem(): Item
    {
        $value = $this->parseBareItem();

        return new Item($value, $this->parseParameters());
    }

    private function parseParameters(): array
    {
        $parameters = [];

        while ($this->peek() === ';') {
            $this->pos++;
            $this->skipSpaces();
            $key = $this->parseKey();
            $value = true;

            if ($this->peek() === '=') {
                $this->pos++;
                $value = $this->parseBareItem();
            }

            $parameters[$key] = $value;
        }

        return $parameters;
    }

    private function parseKey(): string
    {
        $char = $this->peek();

        if ($char === null || ! ($char === '*' || ($char >= 'a' && $char <= 'z'))) {
            throw new ParseException('Invalid key.');
        }

        $start = $this->pos;

        while (! $this->eof()) {
            $char = $this->input[$this->pos];

            if (! (($char >= 'a' && $char <= 'z') || ($char >= '0' && $char <= '9') || in_array($char, ['_', '-', '.', '*'], true))) {
                break;
            }

            $this->pos++;
        }

        return substr($this->input, $start, $this->pos - $start);
    }

    private function parseBareItem(): int|float|string|bool|Token|ByteSequence
    {
        $char = $this->peek();

        return match (true) {
            $char === null => throw new ParseException('Unexpected end of input.'),
            $char === '-' || ctype_digit($char) => $this->parseNumber(),
            $char === '"' => $this->parseString(),
            $char === '*' || ctype_alpha($char) => $this->parseToken(),
            $char === ':' => $this->parseByteSequence(),
            $char === '?' => $this->parseBoolean(),
            default => throw new ParseException('Invalid bare item.'),
        };
    }

    private function parseNumber(): int|float
    {
        $sign = 1;

        if ($this->peek() === '-') {
            $sign = -1;
            $this->pos++;
        }

        $start = $this->pos;
        $decimal = false;

        while (! $this->eof()) {
            $char = $this->input[$this->pos];

            if (ctype_digit($char)) {
                $this->pos++;
            } elseif ($char === '.' && ! $decimal) {
                if ($this->pos - $start > 12) {
                    throw new ParseException('Decimal integer component too long.');
                }

                $decimal = true;
                $this->pos++;
            } else {
                break;
            }

            if (! $decimal && $this->pos - $start > 15) {
                throw new ParseException('Integer too long.');
            }

            if ($decimal && $this->pos - $start > 16) {
                throw new ParseException('Decimal too long.');
            }
        }

        $number = substr($this->input, $start, $this->pos - $start);

        if ($number === '' || ! ctype_digit($number[0])) {
            throw new ParseException('Invalid number.');
        }

        if (! $decimal) {
            return $sign * (int) $number;
        }

        if (str_ends_with($number, '.')) {
            throw new ParseException('Decimal must have a fractional component.');
        }

        if (strlen($number) - strpos($number, '.') - 1 > 3) {
            throw new ParseException('Decimal fractional component too long.');
        }

        return $sign * (float) $number;
    }

    private function parseString(): string
    {
        $this->pos++;
        $out = '';

        while (! $this->eof()) {
            $char = $this->input[$this->pos++];

            if ($char === '\\') {
                $next = $this->input[$this->pos] ?? null;

                if ($next !== '"' && $next !== '\\') {
                    throw new ParseException('Invalid string escape.');
                }

                $out .= $next;
                $this->pos++;

                continue;
            }

            if ($char === '"') {
                return $out;
            }

            $ord = ord($char);

            if ($ord < 0x20 || $ord > 0x7E) {
                throw new ParseException('Invalid string character.');
            }

            $out .= $char;
        }

        throw new ParseException('Unterminated string.');
    }

    private function parseToken(): Token
    {
        $start = $this->pos;
        $this->pos++;

        while (! $this->eof()) {
            $char = $this->input[$this->pos];

            if (! (ctype_alnum($char) || str_contains('!#$%&\'*+-.^_`|~:/', $char))) {
                break;
            }

            $this->pos++;
        }

        return new Token(substr($this->input, $start, $this->pos - $start));
    }

    private function parseByteSequence(): ByteSequence
    {
        $this->pos++;
        $end = strpos($this->input, ':', $this->pos);

        if ($end === false) {
            throw new ParseException('Unterminated byte sequence.');
        }

        $encoded = substr($this->input, $this->pos, $end - $this->pos);
        $this->pos = $end + 1;

        if ($encoded !== '' && ! preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $encoded)) {
            throw new ParseException('Invalid byte sequence.');
        }

        $decoded = base64_decode($encoded, true);

        if ($decoded === false) {
            throw new ParseException('Invalid byte sequence encoding.');
        }

        return new ByteSequence($decoded);
    }

    private function parseBoolean(): bool
    {
        $this->pos++;
        $char = $this->input[$this->pos] ?? null;
        $this->pos++;

        return match ($char) {
            '1' => true,
            '0' => false,
            default => throw new ParseException('Invalid boolean.'),
        };
    }

    private function peek(): ?string
    {
        return $this->input[$this->pos] ?? null;
    }

    private function eof(): bool
    {
        return $this->pos >= $this->len;
    }

    private function skipSpaces(): void
    {
        while (! $this->eof() && $this->input[$this->pos] === ' ') {
            $this->pos++;
        }
    }

    private function skipOws(): void
    {
        while (! $this->eof() && ($this->input[$this->pos] === ' ' || $this->input[$this->pos] === "\t")) {
            $this->pos++;
        }
    }

    private function assertEnd(): void
    {
        if (! $this->eof()) {
            throw new ParseException('Unexpected trailing characters.');
        }
    }
}
