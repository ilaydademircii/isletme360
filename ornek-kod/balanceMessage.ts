import { formatDate } from './format'
import { formatMoney } from './numbers'

/** What is written to a customer about his balance: who writes, what he owes (and what of it is due), and where to pay if the işletme gave an account. */
export function balanceMessage({ company, name, balance, dueAmount, dueSince, iban }: { company: string; name: string; balance: string; dueAmount?: string | null; dueSince?: string | null; iban?: string | null }): string {
  const lines = [`Sayın ${name},`, `${company === '' ? 'İşletmemiz' : company} nezdindeki açık hesap bakiyeniz ${formatMoney(balance)}.`]

  if (dueAmount && Number(dueAmount) > 0) {
    lines.push(`Bunun ${formatMoney(dueAmount)} tutarındaki kısmının vadesi ${dueSince ? `${formatDate(dueSince)} tarihinde ` : ''}gelmiştir.`)
  }

  if (iban && iban.trim() !== '') {
    lines.push(`Ödeme için IBAN: ${iban.trim()}`)
  }

  lines.push('İyi günler dileriz.')

  return lines.join('\n')
}

/** A Turkish phone number as WhatsApp wants it (90 and ten digits), or null when it is not one. */
export function internationalPhone(phone: string | null | undefined): string | null {
  const digits = (phone ?? '').replace(/\D+/g, '')

  if (digits.length === 11 && digits.startsWith('0')) {
    return `90${digits.slice(1)}`
  }

  if (digits.length === 10 && digits.startsWith('5')) {
    return `90${digits}`
  }

  if (digits.length === 12 && digits.startsWith('90')) {
    return digits
  }

  return null
}

/** WhatsApp opened on the customer's number with the message ready (no number: WhatsApp asks who to send it to). */
export function whatsappLink(phone: string | null | undefined, text: string): string {
  return `https://wa.me/${internationalPhone(phone) ?? ''}?text=${encodeURIComponent(text)}`
}

/** The messages app opened on the customer's number with the message ready. */
export function smsLink(phone: string | null | undefined, text: string): string {
  const number = internationalPhone(phone)

  return `sms:${number === null ? '' : `+${number}`}?&body=${encodeURIComponent(text)}`
}
