<?php

use PHPUnit\Framework\TestCase;

final class CrawlersTest extends TestCase {

	public function test_a_robot_is_recognised_by_the_name_it_announces() {
		$this->assertSame( 'GPTBot', Perysee_Crawlers::robot( 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)' ) );
		$this->assertSame( 'ClaudeBot', Perysee_Crawlers::robot( 'claudebot/1.0' ) );
		$this->assertSame( '', Perysee_Crawlers::robot( 'Mozilla/5.0 (Windows NT 10.0) Firefox/140.0' ) );
	}

	public function test_fetches_add_up_and_the_list_is_bounded() {
		$buffer = Perysee_Crawlers::add( Perysee_Crawlers::add( array(), 'GPTBot', '/a' ), 'GPTBot', '/a' );
		$this->assertSame( array( array( 'bot' => 'GPTBot', 'path' => '/a', 'count' => 2 ) ), array_values( $buffer ) );
		for ( $i = 0; $i < 200; $i++ ) {
			$buffer = Perysee_Crawlers::add( $buffer, 'GPTBot', '/p' . $i );
		}
		$this->assertCount( Perysee_Crawlers::LIMIT, $buffer );
		$this->assertSame( '/guide', Perysee_Crawlers::path( '/guide?utm_source=x' ) );
	}
}
