import { describe, expect, it } from 'vitest'
import { MAX_MESSAGE } from '../api/types'
import { dictionaries, type Lang } from '../i18n'
import { OCCASIONS, applySuggestion, canOffer, labelKey, pickOccasions, textKey } from './suggestions'

const FRANCHISE = /harry|potter|hogwarts|weasley|granger|dumbledore|voldemort|gryffindor|slytherin|ravenclaw|hufflepuff|muggle|warner|rowling|quidditch/i

describe('suggestions by occasion', () => {
  for (const lang of ['en', 'pt'] as Lang[]) {
    describe(lang, () => {
      it('has between 4 and 6 occasions, each with a label and a text', () => {
        expect(OCCASIONS.length).toBeGreaterThanOrEqual(4)
        expect(OCCASIONS.length).toBeLessThanOrEqual(6)
        for (const o of OCCASIONS) {
          expect(dictionaries[lang][labelKey(o)].length).toBeGreaterThan(0)
          expect(dictionaries[lang][textKey(o)].length).toBeGreaterThan(0)
        }
      })

      it(`every text fits in ${MAX_MESSAGE} characters`, () => {
        for (const o of OCCASIONS) expect(dictionaries[lang][textKey(o)].length).toBeLessThanOrEqual(MAX_MESSAGE)
      })

      it('uses no name or brand of the franchise', () => {
        for (const o of OCCASIONS) expect(`${dictionaries[lang][labelKey(o)]} ${dictionaries[lang][textKey(o)]}`).not.toMatch(FRANCHISE)
      })
    })
  }
})

describe('the filling rule', () => {
  it('fills an empty field', () => {
    expect(applySuggestion('', 'HELLO')).toBe('HELLO')
  })

  it('never replaces what a person typed, even a single space', () => {
    expect(applySuggestion('my own words', 'HELLO')).toBeNull()
    expect(applySuggestion(' ', 'HELLO')).toBeNull()
  })

  it('is only offered while the field is empty', () => {
    expect(canOffer('')).toBe(true)
    expect(canOffer('a')).toBe(false)
  })

  it('rotates: three occasions from a given offset, wrapping around, always distinct', () => {
    expect(pickOccasions(0)).toEqual(OCCASIONS.slice(0, 3))
    const wrapped = pickOccasions(OCCASIONS.length - 1)
    expect(wrapped[0]).toBe(OCCASIONS[OCCASIONS.length - 1])
    expect(wrapped[1]).toBe(OCCASIONS[0])
    for (let i = 0; i < OCCASIONS.length; i++) expect(new Set(pickOccasions(i)).size).toBe(3)
    expect(pickOccasions(-1)).toHaveLength(3)
  })
})
