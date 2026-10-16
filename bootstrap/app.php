<?php

namespace Bootstrap;

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;

/**
 * Laravel Application Bootstrap
 * Minimal bootstrap for SIMA platform.
 */

class App
{
    protected static $instance;

    public static function getContainer(): Container
    {
        if (!self::$instance) {
            self::$instance = new Container();
        }
        return self::$instance;
    }

    public static function call($callback, array $parameters = [], $defaultMethod = null)
    {
        return self::getContainer()->call($callback, $parameters, $defaultMethod);
    }

    public static function make($abstract, array $parameters = [])
    {
        return self::getContainer()->make($abstract, $parameters);
    }

    public static function bind($abstract, $concrete = null, $shared = false)
    {
        self::getContainer()->bind($abstract, $concrete, $shared);
    }

    public static function singleton($abstract, $concrete = null)
    {
        self::getContainer()->singleton($abstract, $concrete);
    }

    public static function instance($abstract, $instance)
    {
        self::getContainer()->instance($abstract, $instance);
    }

    public static function extends($abstract, $closure)
    {
        self::getContainer()->extend($abstract, $closure);
    }

    public static function config($key = null, $default = null)
    {
        return self::getContainer()->make('config')->get($key, $default);
    }

    public static function env($key, $default = null)
    {
        return self::getContainer()->make('env')->get($key, $default);
    }
}
