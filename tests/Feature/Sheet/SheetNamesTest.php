<?php

namespace Tests\Feature\Sheet;

use App\Support\SheetNames;
use PHPUnit\Framework\TestCase;

/** The sheet's name column often holds two people ("A & B", "A and B"): which one is the main guest, and which names are not people at all. */
class SheetNamesTest extends TestCase
{
    public function test_two_people_joined_by_an_ampersand_or_and_are_split_with_the_first_as_main(): void
    {
        $this->assertSame(['Mayala Banda', 'Simakala Mutombo'], SheetNames::split('Mayala Banda & Simakala Mutombo'));
        $this->assertSame(['Mayala Banda', 'Simakala Mutombo'], SheetNames::split('Mayala Banda and Simakala Mutombo'));
        $this->assertSame(['MAYALA BANDA', 'SIMAKALA MUTOMBO'], SheetNames::split('MAYALA BANDA AND SIMAKALA MUTOMBO'), 'AND in capitals; the case is left to PersonName');
        $this->assertSame(['Mr John Smith', 'Mrs Mary Smith'], SheetNames::split('Mr John Smith & Mrs Mary Smith'));
        $this->assertSame(['Mr John Smith', 'Dr Mary Jones'], SheetNames::split('Mr  John   Smith  AND  Dr Mary Jones'), 'extra spaces');
        $this->assertSame(['Banda', 'Mutombo'], SheetNames::split('Banda&Mutombo'), 'an ampersand needs no spaces around it');
    }

    public function test_a_name_with_one_person_is_not_split(): void
    {
        $this->assertNull(SheetNames::split('Mayala Banda'));
        $this->assertNull(SheetNames::split(''));
        $this->assertNull(SheetNames::split(null));
        $this->assertNull(SheetNames::split('Anderson Sandra'), 'and inside a word is not a connector');
        $this->assertNull(SheetNames::split('Alexander Bandari'));
    }

    public function test_more_than_two_people_are_all_split(): void
    {
        $this->assertSame(['Ana', 'Ben', 'Cleo'], SheetNames::split('Ana & Ben & Cleo'));
        $this->assertSame(['Ana', 'Ben', 'Cleo'], SheetNames::split('Ana, Ben & Cleo'), 'a comma splits inside a list that ends with and / &');
        $this->assertSame(['Ana Paul', 'Ben Ray', 'Cleo Sun'], SheetNames::split('Ana Paul, Ben Ray and Cleo Sun'));
        $this->assertSame(['Ana', 'Ben', 'Cleo'], SheetNames::split('Ana & Ben and Cleo'));
        $this->assertNull(SheetNames::split('Smith, John'), 'a comma on its own is one name');
        $this->assertNull(SheetNames::split('Smith, John Paul'));
    }

    public function test_a_title_joined_to_a_title_is_one_couple_not_two_guests(): void
    {
        $this->assertNull(SheetNames::split('Mr & Mrs Smith'));
        $this->assertNull(SheetNames::split('Mr and Mrs John Smith'));
        $this->assertNull(SheetNames::split('Mr. & Mrs. Smith'));
        $this->assertNull(SheetNames::split('Dr and Smith'), 'a lone title is not a person');
        $this->assertNull(SheetNames::split('John Smith &'));
        $this->assertNull(SheetNames::split('& John Smith'));
    }

    public function test_company_looking_names_and_the_same_name_twice_are_left_whole(): void
    {
        $this->assertNull(SheetNames::split('Smith and Sons'));
        $this->assertNull(SheetNames::split('Smith & Sons Ltd'));
        $this->assertNull(SheetNames::split('Bell & Co'));
        $this->assertNull(SheetNames::split('Johnson & Johnson'), 'the same person twice is not two people');
        $this->assertNull(SheetNames::split('Jean-Pierre and Associates'));
        $this->assertNull(SheetNames::split('Mukendi Group & Partners'));
    }

    public function test_accents_and_case_do_not_hide_a_split(): void
    {
        $this->assertSame(['José Müller', 'Zoë Ndaye'], SheetNames::split('José Müller & Zoë Ndaye'));
        $this->assertSame(['hamuli abel', 'kabazo mireille'], SheetNames::split('hamuli abel and kabazo mireille'));
    }

    public function test_the_key_of_a_row_is_its_first_person(): void
    {
        $this->assertSame('mayala-banda', SheetNames::key('Mayala Banda & Simakala Mutombo'));
        $this->assertSame('mayala-banda', SheetNames::key('Mr Mayala Banda and Mrs Simakala Mutombo'));
        $this->assertSame('mayala-banda', SheetNames::key('Mayala Banda'));
        $this->assertSame('smith', SheetNames::key('Mr & Mrs Smith'), 'a couple with one surname is one name');
        $this->assertSame(SheetNames::key('Armand Adon'), SheetNames::key('Mr ARMAND ADON'));
    }

    public function test_the_combined_key_is_the_same_people_in_any_order_and_spelling(): void
    {
        $this->assertSame(SheetNames::all('A Person & B Other'), SheetNames::all('b other AND Mr a person'));
        $this->assertNotSame(SheetNames::all('A Person & B Other'), SheetNames::all('A Person'));
        $this->assertSame(SheetNames::all('A Person'), SheetNames::all('Mr A PERSON'));
    }

    public function test_compose_writes_the_names_back_the_way_the_sheet_reads_them(): void
    {
        $this->assertSame('Mr Ana Paul', SheetNames::compose('Mr Ana Paul', []));
        $this->assertSame('Mr Ana Paul & Mrs Ben Ray', SheetNames::compose('Mr Ana Paul', ['Mrs Ben Ray']));
        $this->assertSame('Ana & Ben & Cleo', SheetNames::compose('Ana', ['Ben', 'Cleo']));
        $this->assertSame('Ana & Ben', SheetNames::compose('Ana', ['Ben', 'ben', ' ', 'Ana']), 'the same person is written once');
    }
}
