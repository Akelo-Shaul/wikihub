// ═══════════════════════════════════════════════════════════════════
//  WikiHub DMS — Google Apps Script (Drive-only integration)
//  Web App called by PHP backend. Optional: polling → webhook to DMS.
//  No Sheets/Docs — root = WikiHub, categories = folders, links = shortcuts/.txt
// ═══════════════════════════════════════════════════════════════════

/**
 * doPost — Web App entry. PHP sends JSON: { secret, action, ...params }.
 * Validates DMS_SECRET then runs the requested action.
 */
function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    var props = PropertiesService.getScriptProperties();
    var secret = props.getProperty('DMS_SECRET');

    if (!secret || data.secret !== secret) {
      return jsonResponse({ error: 'Unauthorized' }, 401);
    }

    var action = data.action || '';
    var result;

    switch (action) {
      case 'ping':
        result = { pong: true, timestamp: new Date().toISOString() };
        break;
      case 'findOrCreateRootFolder':
        result = findOrCreateRootFolder(data.orgName, data.storedFolderId || null);
        break;
      case 'createFolder':
        result = createFolder_(data.name, data.parentId);
        break;
      case 'findOrCreateFolder':
        result = findOrCreateFolder_(data.name, data.parentId);
        break;
      case 'createShortcut':
        result = createShortcut_(data.name, data.targetId, data.parentId);
        break;
      case 'createTextFile':
        result = createTextFile_(data.name, data.content, data.parentId);
        break;
      case 'listContents':
        result = listContents_(data.folderId);
        break;
      case 'setPermissions':
        result = setPermissions_(data.folderId, data.members);
        break;
      case 'deleteFile':
        result = deleteFile_(data.fileId);
        break;
      default:
        return jsonResponse({ error: 'Unknown action: ' + action }, 400);
    }
    return jsonResponse({ ok: true, result: result });
  } catch (err) {
    Logger.log('doPost error: ' + err.message + '\n' + err.stack);
    return jsonResponse({ error: err.message }, 500);
  }
}

/**
 * doGet — Health check for the Web App.
 */
function doGet(e) {
  return jsonResponse({
    status: 'WikiHub DMS AppScript running',
    version: '1.0',
    timestamp: new Date().toISOString()
  });
}

// ── Drive actions (used by PHP or by polling) ─────────────────────

function findOrCreateRootFolder(orgName, storedFolderId) {
  var folderName = 'WikiHub - ' + orgName;
  if (storedFolderId) {
    try {
      var folder = DriveApp.getFolderById(storedFolderId);
      if (!folder.isTrashed()) {
        return { id: folder.getId(), url: folder.getUrl(), created: false };
      }
    } catch (e) {
      Logger.log('Stored folder ID not accessible: ' + storedFolderId);
    }
  }
  var iterator = DriveApp.getFoldersByName(folderName);
  while (iterator.hasNext()) {
    var folder = iterator.next();
    var parents = folder.getParents();
    if (parents.hasNext() && parents.next().getId() === DriveApp.getRootFolder().getId()) {
      return { id: folder.getId(), url: folder.getUrl(), created: false };
    }
  }
  var newFolder = DriveApp.getRootFolder().createFolder(folderName);
  return { id: newFolder.getId(), url: newFolder.getUrl(), created: true };
}

function createFolder_(name, parentId) {
  var parent = DriveApp.getFolderById(parentId);
  var folder = parent.createFolder(name);
  return { id: folder.getId(), url: folder.getUrl() };
}

function findOrCreateFolder_(name, parentId) {
  var parent = DriveApp.getFolderById(parentId);
  var iterator = parent.getFoldersByName(name);
  if (iterator.hasNext()) {
    var folder = iterator.next();
    return { id: folder.getId(), url: folder.getUrl(), created: false };
  }
  var folder = parent.createFolder(name);
  return { id: folder.getId(), url: folder.getUrl(), created: true };
}

function createShortcut_(name, targetId, parentId) {
  var token = ScriptApp.getOAuthToken();
  var payload = {
    name: name,
    mimeType: 'application/vnd.google-apps.shortcut',
    parents: [parentId],
    shortcutDetails: { targetId: targetId }
  };
  var response = UrlFetchApp.fetch('https://www.googleapis.com/drive/v3/files', {
    method: 'post',
    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
    payload: JSON.stringify(payload),
    muteHttpExceptions: true
  });
  var file = JSON.parse(response.getContentText());
  if (!file.id) {
    throw new Error('Shortcut creation failed: ' + (file.error ? file.error.message : 'Unknown error'));
  }
  return { id: file.id };
}

function createTextFile_(name, content, parentId) {
  var baseName = name.replace(/\.txt$/i, '');
  var parent = DriveApp.getFolderById(parentId);
  var file = parent.createFile(baseName + '.txt', content, MimeType.PLAIN_TEXT);
  return { id: file.getId() };
}

function listContents_(folderId) {
  var token = ScriptApp.getOAuthToken();
  var q = encodeURIComponent("'" + folderId + "' in parents and trashed = false");
  var fields = 'files(id,name,mimeType,shortcutDetails(targetId,targetMimeType))';
  var response = UrlFetchApp.fetch(
    'https://www.googleapis.com/drive/v3/files?q=' + q + '&fields=' + fields + '&pageSize=1000',
    { headers: { 'Authorization': 'Bearer ' + token }, muteHttpExceptions: true }
  );
  var data = JSON.parse(response.getContentText());
  if (data.error) throw new Error('listContents failed: ' + data.error.message);
  return data.files || [];
}

function setPermissions_(folderId, members) {
  var token = ScriptApp.getOAuthToken();
  var url = 'https://www.googleapis.com/drive/v3/files/' + folderId + '/permissions';
  var results = [];
  for (var i = 0; i < members.length; i++) {
    var member = members[i];
    try {
      var response = UrlFetchApp.fetch(url, {
        method: 'post',
        headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
        payload: JSON.stringify({
          role: member.isAdmin ? 'writer' : 'reader',
          type: 'user',
          emailAddress: member.email,
          sendNotificationEmail: false
        }),
        muteHttpExceptions: true
      });
      results.push({ email: member.email, ok: response.getResponseCode() < 300 });
    } catch (err) {
      results.push({ email: member.email, ok: false, error: err.message });
    }
  }
  return results;
}

function deleteFile_(fileId) {
  DriveApp.getFileById(fileId).setTrashed(true);
  return { ok: true };
}

// ── Polling: Drive changes → webhook to DMS ───────────────────────

function pollDriveChanges() {
  var props = PropertiesService.getScriptProperties();
  var wikihubFolderId = props.getProperty('WIKIHUB_FOLDER_ID');
  var webhookUrl = props.getProperty('WEBHOOK_URL');
  var secret = props.getProperty('DMS_SECRET');
  var storedPageToken = props.getProperty('DRIVE_PAGE_TOKEN');

  if (!wikihubFolderId || !webhookUrl) return;

  var token = ScriptApp.getOAuthToken();

  if (!storedPageToken) {
    var res = UrlFetchApp.fetch('https://www.googleapis.com/drive/v3/changes/startPageToken', {
      headers: { 'Authorization': 'Bearer ' + token },
      muteHttpExceptions: true
    });
    var data = JSON.parse(res.getContentText());
    if (data.startPageToken) props.setProperty('DRIVE_PAGE_TOKEN', data.startPageToken);
    return;
  }

  var pageToken = storedPageToken;
  var allChanges = [];

  while (pageToken) {
    var url = 'https://www.googleapis.com/drive/v3/changes?pageToken=' + encodeURIComponent(pageToken) +
              '&fields=nextPageToken,newStartPageToken,changes(fileId,removed,file(id,name,mimeType,parents,trashed,shortcutDetails(targetId,targetMimeType)))';
    var res = UrlFetchApp.fetch(url, {
      headers: { 'Authorization': 'Bearer ' + token },
      muteHttpExceptions: true
    });
    var data = JSON.parse(res.getContentText());
    if (data.error) break;
    allChanges = allChanges.concat(data.changes || []);
    if (data.newStartPageToken) {
      props.setProperty('DRIVE_PAGE_TOKEN', data.newStartPageToken);
      pageToken = null;
    } else {
      pageToken = data.nextPageToken;
    }
  }

  if (allChanges.length === 0) return;

  var catContents = listContents_(wikihubFolderId);
  var categoryFolderIds = [];
  for (var c = 0; c < catContents.length; c++) {
    if (catContents[c].mimeType === 'application/vnd.google-apps.folder') {
      categoryFolderIds.push(catContents[c].id);
    }
  }

  for (var i = 0; i < allChanges.length; i++) {
    var change = allChanges[i];
    if (change.removed || !change.file || change.file.trashed) continue;
    var file = change.file;
    var parentId = (file.parents && file.parents[0]) ? file.parents[0] : null;
    var eventType = null;

    if (parentId === wikihubFolderId) {
      if (file.mimeType === 'application/vnd.google-apps.folder') eventType = 'new_category_candidate';
    } else if (categoryFolderIds.indexOf(parentId) !== -1) {
      eventType = 'new_link_candidate';
    }

    if (!eventType) continue;

    var shortcutTargetId = (file.shortcutDetails && file.shortcutDetails.targetId) ? file.shortcutDetails.targetId : null;
    UrlFetchApp.fetch(webhookUrl, {
      method: 'post',
      contentType: 'application/json',
      payload: JSON.stringify({
        secret: secret,
        event: 'item_created',
        eventType: eventType,
        wikihubFolderId: wikihubFolderId,
        file: {
          id: file.id,
          name: file.name,
          mimeType: file.mimeType,
          parentId: parentId,
          shortcutTargetId: shortcutTargetId
        }
      }),
      muteHttpExceptions: true
    });
  }
}

// ── Script properties & one-time setup ─────────────────────────────

function setScriptProperties(webhookUrl, dmsSecret, wikihubId) {
  var props = PropertiesService.getScriptProperties();
  props.setProperties({ 'WEBHOOK_URL': webhookUrl, 'DMS_SECRET': dmsSecret });
  if (wikihubId) props.setProperty('WIKIHUB_FOLDER_ID', wikihubId);
}

function setWikiHubFolderId(folderId) {
  PropertiesService.getScriptProperties().setProperty('WIKIHUB_FOLDER_ID', folderId);
}

function setupPollingTrigger() {
  var existing = ScriptApp.getProjectTriggers();
  for (var i = 0; i < existing.length; i++) {
    if (existing[i].getHandlerFunction() === 'pollDriveChanges') {
      ScriptApp.deleteTrigger(existing[i]);
    }
  }
  ScriptApp.newTrigger('pollDriveChanges').timeBased().everyMinutes(5).create();
}

function checkProperties() {
  var props = PropertiesService.getScriptProperties().getProperties();
  for (var key in props) {
    Logger.log(key + ' = ' + (key === 'DMS_SECRET' ? '***' : props[key]));
  }
}

/**
 * One-time setup: run this from the Apps Script editor after setting your values.
 * DMS_SECRET must match APPS_SCRIPT_SECRET in PHP .env and .env.production.
 */
function runSetup() {
  setScriptProperties(
    'https://fundibora.ke/api/webhooks/drive',  // Webhook URL (DMS backend)
    'f8K2mP9xL5qR7wT1vS4bN8jG3hD6yC0z',       // DMS_SECRET (same as APPS_SCRIPT_SECRET in PHP .env)
    ''                                          // WIKIHUB_FOLDER_ID (leave empty; set after first setup)
  );
}

// ── Helpers ──────────────────────────────────────────────────────

function jsonResponse(data, statusCode) {
  statusCode = statusCode || 200;
  var output = ContentService.createTextOutput(JSON.stringify(data))
    .setMimeType(ContentService.MimeType.JSON);
  return output;
}
