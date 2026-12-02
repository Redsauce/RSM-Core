<?php
require_once __DIR__ . '/RSMqueryText.php';
// Database connection startup
require_once "RSMitemsManagement.php";
require_once "RSMlistsManagement.php";
require_once "RSMglobalVariables.php";
require_once "RSMtokensManagement.php";

function checkTriggeredEvents($clientID)
{
    global $RSMcreatedItemIDs;
    global $RSMupdatedItemIDs;
    global $RSMdeletedItemIDs;
    global $RSMsplitTriggers;

    $eventsHandlerToken = getGlobalVariableValue("eventsHandler.token", $clientID);

    // This token must be defined in the global variables in order for the triggers to be enabled
    if ($eventsHandlerToken == "") {
        $RSMsplitTriggers = false;
        return;
    }

    // Check if there are events associated to the items creation
    if (count($RSMcreatedItemIDs) > 0) {
        $createdItemTypeIDs = array();

        foreach ($RSMcreatedItemIDs as $group) {
            $elements = explode(",", $group);
            if (!in_array($elements[0], $createdItemTypeIDs)) {
                $createdItemTypeIDs[] = $elements[0];
            }
        }

        $triggerIDs = getTriggerIDs($createdItemTypeIDs, $clientID, "triggerTypeCreateItem");


        if (count($triggerIDs) > 0) {

            // When we have RSMsplitTriggers enabled, we queue an action for each item
            if ($RSMsplitTriggers) {
                foreach ($RSMcreatedItemIDs as $oneCreatedItemID) {
                    $affectedItemID = array();
                    array_push($affectedItemID, $oneCreatedItemID);
                    queueActions($affectedItemID, $triggerIDs, "itemsCreated", $eventsHandlerToken);
                }
            } else {
                queueActions($RSMcreatedItemIDs, $triggerIDs, "itemsCreated", $eventsHandlerToken);
            }

        }

    }

    // Check if there are events associated to the items update
    if (count($RSMupdatedItemIDs) > 0) {
        $updatedItemTypeIDs = array();

        foreach ($RSMupdatedItemIDs as $group) {
            $elements = explode(",", $group);
            if (!in_array($elements[0], $updatedItemTypeIDs)) {
                $updatedItemTypeIDs[] = $elements[0];
            }
        }

        $triggerIDs = getTriggerIDs($updatedItemTypeIDs, $clientID, "triggerTypeUpdateItem");

        if (count($triggerIDs) > 0) {

            // When we have RSMsplitTriggers enabled, we queue an action for each item
            if ($RSMsplitTriggers) {
                foreach ($RSMupdatedItemIDs as $oneUpdatedItemID) {
                    $affectedItemID = array();
                    array_push($affectedItemID, $oneUpdatedItemID);
                    queueActions($affectedItemID, $triggerIDs, "itemsUpdated", $eventsHandlerToken);
                }
            } else {
                queueActions($RSMupdatedItemIDs, $triggerIDs, "itemsUpdated", $eventsHandlerToken);
            }

        }

    }

    // Check if there are events associated to the items deletion
    if (count($RSMdeletedItemIDs) > 0) {
        $deletedItemTypeIDs = array();

        foreach ($RSMdeletedItemIDs as $group) {
            $elements = explode(",", $group);
            if (!in_array($elements[0], $deletedItemTypeIDs)) {
                $deletedItemTypeIDs[] = $elements[0];
            }
        }

        $triggerIDs = getTriggerIDs($deletedItemTypeIDs, $clientID, "triggerTypeDeleteItem");

        if (count($triggerIDs) > 0) {
            queueActions($RSMdeletedItemIDs, $triggerIDs, "itemsDeleted", $eventsHandlerToken);
        }
    }

    $RSMsplitTriggers = false;

}

function getTriggerIDs($itemTypeIDs, $clientID, $mode)
{

    // This function returns an array of triggers to trigger for the array of created / updated / deleted itemTypeIDs
    $triggerIDs = array();

    // Recover the IDs and values needed to create the filter
    $triggerTypeValue = getValue(getClientListValueID_RelatedWith(getAppListValueID($mode), $clientID), $clientID);
    $triggerItemTypeID           = getClientItemTypeID_RelatedWith_byName('eventTrigger', $clientID);
    $triggerTypePropertyID        = getClientPropertyID_RelatedWith_byName('eventTrigger.type', $clientID);
    $triggerItemTypesPropertyID   = getClientPropertyID_RelatedWith_byName('eventTrigger.data', $clientID);

    // If someone of the earlies variables is wrong, we notify as a trigger error
    if ($triggerTypeValue=='' || $triggerItemTypeID==0 || $triggerTypePropertyID==0 || $triggerItemTypesPropertyID==0) {

        RSError("Error returning the related trigger IDs with this parameters ItemTypeIDs: ".print_r($itemTypeIDs, true).
        "clientID: ".$clientID.chr(13).
        "mode: ".$mode.chr(13).chr(13).
        "RESULTS".chr(13).
        "TriggerTypePV: ".$triggerTypeValue.chr(13).
        "TriggerITID: ".$triggerItemTypeID.chr(13).
        "TriggerTypePID: ".$triggerTypePropertyID.chr(13).
        "TriggerItemTypesPID: ".$triggerItemTypesPropertyID, "Trigger");

    } else {
        // Build filter properties array
        $filterProperties   = array();
        $filterProperties[] = array('ID' => $triggerTypePropertyID,      'value' => $triggerTypeValue, 'mode' => "=");
        $filterProperties[] = array('ID' => $triggerItemTypesPropertyID, 'value' => implode(",", $itemTypeIDs)  , 'mode' => "IN");

        // Build return properties array
        $returnProperties = array();

        // Filter triggers
        $results = getFilteredItemsIDs($triggerItemTypeID, $clientID, $filterProperties, $returnProperties);


        foreach ($results as $result) {
            $triggerIDs[] = $result["ID"];
        }
    }

    return $triggerIDs;
}

function getActionIDsByItemTypeIDs($itemTypeIDs, $clientID, $mode)
{
    $triggerIDs = getTriggerIDs($itemTypeIDs, $clientID, $mode);
    return getActionIDsFromTriggerIDs($triggerIDs, $clientID);
}

// This function returns an array with the IDs of the actions, that should be executed by this URL trigger
function getActionsByURLTriggerName($trigger, $clientID)
{

    // Recover typeID and propertiesID from triggers
    $propertyURL                  = getValue(getClientListValueID_RelatedWith(getAppListValueID('triggerTypeUrl'), $clientID), $clientID);
    $clientTriggerTypeID          = getClientItemTypeID_RelatedWith_byName('eventTrigger', $clientID);
    $clientTriggerTypePropertyID  = getClientPropertyID_RelatedWith_byName('eventTrigger.type', $clientID);
    $clientTriggerDataPropertyID  = getClientPropertyID_RelatedWith_byName('eventTrigger.data', $clientID);

    // Build filter properties array
    $filterProperties   = array();
    $filterProperties[] = array('ID' => $clientTriggerTypePropertyID, 'value' => $propertyURL);
    $filterProperties[] = array('ID' => $clientTriggerDataPropertyID, 'value' => $trigger);

    // Build return properties array
    $returnProperties = array();

    // Filter triggers
    $results = getFilteredItemsIDs($clientTriggerTypeID, $clientID, $filterProperties, $returnProperties);

    $triggerIDs = array();

    foreach ($results as $result) {
        $triggerIDs[] = $result["ID"];
    }

    return getActionsFromTriggerIDs($triggerIDs, $clientID);
}

function getActionIDsFromTriggerIDs($triggerIDs, $clientID)
{
    $clientEventTriggerPropertyID = getClientPropertyID_RelatedWith_byName('eventTrigger.eventID', $clientID);
    $actionIDs = array();

    foreach ($triggerIDs as $triggerID) {
        $actions = explode(",", getItemPropertyValue($triggerID, $clientEventTriggerPropertyID, $clientID));

        foreach ($actions as $action) {
            if (!in_array($action, $actionIDs)) {
                $actionIDs[] = $action;
            }
        }
    }

    return $actionIDs;
}

/**
 * Merge one trigger's actions into the shared list without repeating action IDs.
 * If several triggers reference the same action, keep the lowest numeric priority.
 * If any trigger allows duplicate pending events (avoidDuplication = 'No'), that
 * permission wins over the other triggers' duplicate-prevention setting.
 *
 * Updates both arrays by reference, preserving matching positions and the order
 * in which actions were first encountered. Does not queue or execute any action.
 */
function RSMmergeTriggerActions($actions, $priority, $avoidDuplication, &$actionIDs, &$actionIDsWithPriority)
{
    foreach ($actions as $action) {
        $pos = array_search($action, $actionIDs);
        if ($pos === false) {
            $actionIDs[] = $action;
            $actionIDsWithPriority[] = array("ID" => $action, "priority" => $priority, "avoidDuplication" => $avoidDuplication);
        } else {
            // Reconcile settings for an action already supplied by another trigger.
            if ($actionIDsWithPriority[$pos]["priority"] > $priority) {
                $actionIDsWithPriority[$pos]["priority"] = $priority;
            }
            if ($actionIDsWithPriority[$pos]["avoidDuplication"] != 'No' && $avoidDuplication == 'No') {
                $actionIDsWithPriority[$pos]["avoidDuplication"] = $avoidDuplication;
            }
        }
    }
}

function getActionsFromTriggerIDs($triggerIDs, $clientID)
{
    $clientEventTriggerPropertyID               = getClientPropertyID_RelatedWith_byName('eventTrigger.eventID', $clientID);
    $clientEventTriggerPropertyPriority         = getClientPropertyID_RelatedWith_byName('eventTrigger.priority', $clientID);
    $clientEventTriggerPropertyAvoidDuplication = getClientPropertyID_RelatedWith_byName('eventTrigger.avoidDuplication', $clientID);
    $actionIDs             = array();
    $actionIDsWithPriority = array();

    foreach ($triggerIDs as $triggerID) {
        $actions          = explode(",", getItemPropertyValue($triggerID, $clientEventTriggerPropertyID, $clientID));
        $priority         = $clientEventTriggerPropertyPriority==0?0:getItemPropertyValue($triggerID, $clientEventTriggerPropertyPriority, $clientID);
        $avoidDuplication = $clientEventTriggerPropertyAvoidDuplication==0?"No":getItemPropertyValue($triggerID, $clientEventTriggerPropertyAvoidDuplication, $clientID);

        RSMmergeTriggerActions($actions, $priority, $avoidDuplication, $actionIDs, $actionIDsWithPriority);
    }

    return $actionIDsWithPriority;
}

function getActionScript($actionID, $clientID)
{
    // This function returns an array with the action scripts corresponding with the passed actionID
    // Retrieve the script for each action
    getClientItemTypeID_RelatedWith_byName('event', $clientID);
    $propertyScriptID = getClientPropertyID_RelatedWith_byName('event.actions', $clientID);

    // Filter includes
    return getItemPropertyValue($actionID, $propertyScriptID, $clientID);
}

function getActionToken($actionID, $clientID)
{
    // This function returns an array with the token corresponding with the passed actionID
    // Retrieve the script for each action
    getClientItemTypeID_RelatedWith_byName('event', $clientID);
    $propertyTokenID = getClientPropertyID_RelatedWith_byName('event.token', $clientID);

    // Filter includes
    return getItemPropertyValue($actionID, $propertyTokenID, $clientID);
}

function getActionName($actionID, $clientID)
{
    // This function returns a string with the action name corresponding with the passed actionID
    // Retrieve the script for each action
    getClientItemTypeID_RelatedWith_byName('event', $clientID);
    $propertyNameID = getClientPropertyID_RelatedWith_byName('event.name', $clientID);

    // Filter includes
    return getItemPropertyValue($actionID, $propertyNameID, $clientID);
}

function getIncludesScript($actionID, $clientID)
{
    // This function returns an array with the included scripts corresponding with the passed actionID

    // Retrieve the script for each action
    $includeTypeID    = getClientItemTypeID_RelatedWith_byName('eventInclude', $clientID);
    $propertyScriptID = getClientPropertyID_RelatedWith_byName('eventInclude.actions', $clientID);
    $propertyEventID  = getClientPropertyID_RelatedWith_byName('eventInclude.eventIDs', $clientID);

    // Build filter properties array
    $filterProperties = array();
    $filterProperties[] = array('ID' => $propertyEventID, 'value' => $actionID, 'mode' => 'IN');

    // Build return properties array
    $returnProperties[] = array('ID' => $propertyScriptID, 'name' => 'action');

    // Filter includes
    return getFilteredItemsIDs($includeTypeID, $clientID, $filterProperties, $returnProperties);
}

function queueActions($RSdata, $triggerIDs, $mode, $RStoken)
{
    $clientID = RSclientFromToken($RStoken);
    $actions  = getActionsFromTriggerIDs($triggerIDs, $clientID);

    foreach ($actions as $action) {
        $result = queueEvent($clientID, $action["ID"], implode(";", $RSdata), $action["priority"], $action["avoidDuplication"]);

        // TODO: Send an email if there were a problem
        if (!$result) {
            error_log('Error scheduling job: The events for trigger IDs ' . implode(",", $triggerIDs) . ' could not be queued.' . PHP_EOL);
            error_log('Mode: ' . $mode . PHP_EOL);
            error_log('RSdata: ' . implode(";", $RSdata) . PHP_EOL);
            error_log('RStoken: ' . $RStoken . PHP_EOL);
            error_log('Priority: ' . $action["priority"] . PHP_EOL);
            error_log('Avoid duplication: ' . $action["avoidDuplication"] . PHP_EOL);
        }
    }
}

function queueAction($RSdata, $actionID, $clientID, $priority = 0, $avoidDuplication = 'No', $staffID = 0)
{
    $result = queueEvent($clientID, $actionID, $RSdata, $priority, $avoidDuplication, $staffID);

    // TODO: Send an email if there were a problem
    if (!$result) {
        error_log('Error scheduling job: The event for action ID ' . $actionID . ' could not be queued.' . PHP_EOL);
        error_log('clientID: ' . $clientID . PHP_EOL);
        error_log('ActionID: ' . $actionID . PHP_EOL);
        error_log('RSdata: ' . implode(";", $RSdata) . PHP_EOL);
        error_log('Priority: ' . $priority . PHP_EOL);
        error_log('Avoid duplication: ' . $avoidDuplication . PHP_EOL);
    }
}

function queueEvent($clientID, $actionID, $data, $priority = 0, $avoidDuplication = 'No', $staffID = 0)
{
    // Register the event in the rs_events table

    $eventPID        = getClientPropertyID_RelatedWith_byName("scheduledEvents.event", $clientID);
    $creationDatePID = getClientPropertyID_RelatedWith_byName("scheduledEvents.creationDate", $clientID);
    $executionEndPID = getClientPropertyID_RelatedWith_byName("scheduledEvents.executionEnd", $clientID);
    $parametersPID   = getClientPropertyID_RelatedWith_byName("scheduledEvents.parameters", $clientID);
    $priorityPID     = getClientPropertyID_RelatedWith_byName("scheduledEvents.priority", $clientID);
    $userPID         = getClientPropertyID_RelatedWith_byName("scheduledEvents.userLogin", $clientID);

    if ($eventPID == 0) {
        error_log('RSMeventsManagement.php: queueEvent: scheduledEvents.event property is not related or allowed through the API.' . PHP_EOL);
        return false;
    }

    if ($creationDatePID == 0) {
        error_log('RSMeventsManagement.php: queueEvent: scheduledEvents.creationDate property is not related or allowed through the API.' . PHP_EOL);
        return false;
    }

    if ($executionEndPID == 0) {
        error_log('RSMeventsManagement.php: queueEvent: scheduledEvents.executionEnd property is not related or allowed through the API.' . PHP_EOL);
        return false;
    }

    if ($parametersPID == 0) {
        error_log('RSMeventsManagement.php: queueEvent: scheduledEvents.parameters property is not related or allowed through the API.' . PHP_EOL);
        return false;
    }

    if ($priorityPID == 0) {
        error_log('RSMeventsManagement.php: queueEvent: scheduledEvents.priority property is not related or allowed through the API.' . PHP_EOL);
        return false;
    }

    $pValues   = array();
    $pValues[] = array('ID' => $eventPID       , 'value' => $actionID);
    $pValues[] = array('ID' => $creationDatePID, 'value' => date_create()->format(\RSMcalendarText::DATE_TIME_FORMAT));
    $pValues[] = array('ID' => $parametersPID  , 'value' => $data);
    $pValues[] = array('ID' => $priorityPID    , 'value' => $priority);

    if ($staffID != 0) {

        if ($userPID == 0) {
            error_log('RSMeventsManagement.php: queueEvent: scheduledEvents.userLogin property is not related or allowed through the API.' . PHP_EOL);
            return false;
        }

        $pValues[] = array('ID' => $userPID  , 'value' => $staffID);
    }

    //check if pending event can be duplicated
    $results = array();
    if ($avoidDuplication != 'No') {
        // Construct filterProperties array
        $filterProperties  = array(
            array('ID' => $eventPID       , 'value' => $actionID, 'mode' => "="),
            array('ID' => $parametersPID  , 'value' => $data    , 'mode' => "="),
            array('ID' => $executionEndPID, 'value' => '00-00-00 00:00:00', 'mode' => "=")
        );

        // Construct returnProperties array
        $returnProperties = array();

        // Only existence matters. The longtext lookup index narrows parameters
        // before joining the action and execution date; keep the full-value check.
        $results = getFilteredItemsIDs(parseITID("scheduledEvents", $clientID), $clientID, $filterProperties, $returnProperties, '', false, 1);
    }

    if ($avoidDuplication == 'No' || count($results) == 0) {
        //create pending event only if not equal pending event (not executed) exists or duplication is allowed
        $itemID = createItem($clientID, $pValues);

        if ($itemID == 0) {
            error_log('RSMeventsManagement.php: queueEvent: Event item for clientID ' . intval($clientID)
                . '; actionID=' . intval($actionID) . '; propertyIDs=' . implode(',', array_column($pValues, 'ID'))
                . ' could not be created.' . PHP_EOL);
            return false;
        }
    }

    return true;
}
