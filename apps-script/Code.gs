/**
 * Santa in Our Class: sends the Secret Santa emails from your Gmail account.
 * Paste this whole file into https://script.google.com. It contains no secrets.
 */

/** Run this once from the editor. It asks for permission and creates your secret token. */
function setup() {
  var props = PropertiesService.getScriptProperties();
  var token = props.getProperty('MAIL_TOKEN');
  if (!token) {
    token = (Utilities.getUuid() + Utilities.getUuid()).replace(/-/g, '');
    props.setProperty('MAIL_TOKEN', token);
  }
  console.log('Emails left today: ' + MailApp.getRemainingDailyQuota());
  console.log('Your MAIL_SCRIPT_TOKEN (copy it into Railway only): ' + token);
}

/** The website calls this. */
function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    var expected = PropertiesService.getScriptProperties().getProperty('MAIL_TOKEN');
    if (!expected || data.token !== expected) {
      return reply(false, 'wrong token');
    }
    if (!/^[^\s@,;]+@[^\s@,;]+$/.test(data.to || '') || !data.subject || !data.html) {
      return reply(false, 'missing or invalid email fields');
    }
    if (MailApp.getRemainingDailyQuota() < 1) {
      return reply(false, 'daily Gmail limit reached, try again tomorrow');
    }
    MailApp.sendEmail({
      to: data.to,
      subject: data.subject,
      body: data.text || '',
      htmlBody: data.html,
      name: data.senderName || 'Santa in Our Class'
    });
    return reply(true);
  } catch (err) {
    console.error(err.message);
    return reply(false, err.message);
  }
}

function reply(ok, error) {
  return ContentService.createTextOutput(JSON.stringify(ok ? { ok: true } : { ok: false, error: error }))
    .setMimeType(ContentService.MimeType.JSON);
}
