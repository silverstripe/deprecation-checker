<?php

namespace Fixture;

interface Shape
{
}

trait Marks
{
}

enum Suit
{
    case Hearts;
}

class Square implements Shape
{
    use Marks;
}

function make_square(int $size = 1): Square
{
    return new Square();
}
