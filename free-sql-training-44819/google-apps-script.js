const SQL_FIELDS = [
  ["Full Name", "name"], ["WhatsApp Number", "phone"], ["Email Address", "email"],
  ["Current Status", "status"], ["SQL Experience", "experience"], ["Primary Goal", "goal"],
  ["UTM Source", "utm_source"], ["UTM Medium", "utm_medium"], ["UTM Campaign", "utm_campaign"],
  ["UTM Adgroup", "utm_adgroup"], ["UTM Term", "utm_term"], ["UTM Content", "utm_content"],
  ["GCLID", "gclid"], ["FBCLID", "fbclid"], ["Referrer", "referrer"], ["Landing Page", "landing_page"],
  ["Session ID", "session_id"]
];

function sqlResponse(result, registrationId) {
  return ContentService.createTextOutput(JSON.stringify({
    result: result,
    registration_id: registrationId || ""
  })).setMimeType(ContentService.MimeType.JSON);
}

function sqlVerifiedPayload(event, secret) {
  if (!secret || secret.length < 32 || !event || !event.postData) return null;
  const request = JSON.parse(event.postData.contents);
  const now = Math.floor(Date.now() / 1000);
  if (!request || !Number.isInteger(request.issued) || Math.abs(now - request.issued) > 300 ||
      typeof request.payload !== "string" || request.payload.length > 16000 ||
      typeof request.signature !== "string" || !/^[0-9a-f]{64}$/.test(request.signature)) return null;
  const expected = Utilities.computeHmacSha256Signature(
    request.issued + "." + request.payload, secret, Utilities.Charset.UTF_8
  ).map(value => ("0" + (value & 255).toString(16)).slice(-2)).join("");
  let difference = 0;
  for (let i = 0; i < expected.length; i++) difference |= expected.charCodeAt(i) ^ request.signature.charCodeAt(i);
  if (difference) return null;
  const data = JSON.parse(request.payload);
  if (!data || typeof data.registration_id !== "string" ||
      !/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(data.registration_id) ||
      typeof data.phone !== "string" || !/^\+[1-9][0-9]{6,14}$/.test(data.phone)) return null;
  data.fingerprint = Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, request.payload, Utilities.Charset.UTF_8)
    .map(value => ("0" + (value & 255).toString(16)).slice(-2)).join("");
  return data;
}

function sqlPlainText(value) {
  return typeof value !== "string" ? "" : (/^\s*[=+\-@]/.test(value) ? "'" + value : value);
}

function doPost(event) {
  let lock;
  try {
    const props = PropertiesService.getScriptProperties();
    const data = sqlVerifiedPayload(event, props.getProperty("TLIT_SQL_SHEETS_SECRET"));
    if (!data) return sqlResponse("unauthorized");

    lock = LockService.getScriptLock();
    if (!lock.tryLock(10000)) return sqlResponse("busy");
    const workbook = SpreadsheetApp.getActiveSpreadsheet();
    const sheetName = props.getProperty("SQL_SHEET_NAME");
    const sheet = sheetName ? workbook.getSheetByName(sheetName) : workbook.getActiveSheet();
    if (!sheet) return sqlResponse("error");

    const headers = ["Timestamp"].concat(SQL_FIELDS.map(column => column[0]));
    const lastRow = sheet.getLastRow();
    if (!lastRow) {
      sheet.appendRow(headers.concat("Verified Registration"));
    } else if (sheet.getRange(1, 1, 1, headers.length).getValues()[0].every(value => value === "")) {
      sheet.getRange(1, 1, 1, headers.length).setValues([headers]);
    }
    const width = Math.max(headers.length, sheet.getLastColumn());
    const currentHeaders = sheet.getRange(1, 1, 1, width).getValues()[0];
    let idColumn = currentHeaders.indexOf("Verified Registration") + 1;
    if (idColumn <= headers.length) {
      idColumn = width + 1;
      // A sheet whose last data column is also its last grid column needs room.
      if (idColumn > sheet.getMaxColumns()) sheet.insertColumnAfter(width);
      sheet.getRange(1, idColumn).setValue("Verified Registration");
    }
    const registrationKey = data.registration_id + ":" + data.fingerprint;
    const existing = lastRow > 1 && sheet.getRange(2, idColumn, lastRow - 1, 1)
      .createTextFinder(data.registration_id + ":").findNext();
    if (existing) {
      return existing.getValue() === registrationKey
        ? sqlResponse("success", data.registration_id)
        : sqlResponse("conflict");
    }

    const row = [new Date()].concat(SQL_FIELDS.map(column => sqlPlainText(data[column[1]])));
    while (row.length < idColumn - 1) row.push("");
    row.push(registrationKey);
    sheet.appendRow(row);
    SpreadsheetApp.flush();
    return sqlResponse("success", data.registration_id);
  } catch (error) {
    return sqlResponse("error");
  } finally {
    if (lock && lock.hasLock()) lock.releaseLock();
  }
}
