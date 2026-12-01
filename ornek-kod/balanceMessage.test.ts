import { describe, expect, it } from 'vitest'
import { balanceMessage, internationalPhone, smsLink, whatsappLink } from './balanceMessage'

describe('the balance message', () => {
  it('tells what is owed, what of it is due, and where to pay when the işletme gave an account', () => {
    const text = balanceMessage({ company: 'İzzet-ü İkram', name: 'Diyarsan Vinç', balance: '20360.00', dueAmount: '5000.00', dueSince: '2026-11-20', iban: ' TR00 1234 ' })

    expect(text).toContain('Sayın Diyarsan Vinç,')
    expect(text).toContain('İzzet-ü İkram nezdindeki açık hesap bakiyeniz 20.360,00 TL')
    expect(text).toContain('5.000,00 TL tutarındaki kısmının vadesi 20 Kas 2026 tarihinde gelmiştir')
    expect(text).toContain('Ödeme için IBAN: TR00 1234')
  })

  it('leaves out the due part and the iban when there are none', () => {
    const text = balanceMessage({ company: '', name: 'Ahmet', balance: '900.00', iban: null })

    expect(text).toContain('İşletmemiz nezdindeki')
    expect(text).not.toContain('vadesi')
    expect(text).not.toContain('IBAN')
  })
})

describe('the links', () => {
  it('writes a Turkish number the way WhatsApp wants it, and nothing when it is not a number', () => {
    expect(internationalPhone('0532 111 22 33')).toBe('905321112233')
    expect(internationalPhone('532 111 22 33')).toBe('905321112233')
    expect(internationalPhone('+90 532 111 22 33')).toBe('905321112233')
    expect(internationalPhone('555 111')).toBeNull()
    expect(internationalPhone(null)).toBeNull()
  })

  it('opens WhatsApp and the messages app on that number, or asks who to send to without one', () => {
    expect(whatsappLink('0532 111 22 33', 'Merhaba A')).toBe('https://wa.me/905321112233?text=Merhaba%20A')
    expect(whatsappLink(null, 'x')).toBe('https://wa.me/?text=x')
    expect(smsLink('0532 111 22 33', 'a b')).toBe('sms:+905321112233?&body=a%20b')
    expect(smsLink(null, 'a')).toBe('sms:?&body=a')
  })
})
