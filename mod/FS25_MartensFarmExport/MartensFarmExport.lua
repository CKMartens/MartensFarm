-- MartensFarm Export – FS25
-- Copyright (C) 2026 CKMartens, GPL-3.0 (siehe LICENSE im Repo)
--
-- Hängt sich an FSCareerMissionInfo:saveToXMLFile. Danach ist die careerSavegame.xml
-- noch offen und wird erst anschließend auf die Platte geschrieben. Wir ergänzen dort
-- einen eigenen Block <martensFarm>, den die Web-App über den freigegebenen
-- Savegame-Feed (file=careerSavegame) mitlesen kann.
--
-- Grundsätze:
--   * map-unabhängig und roh: alles, was das Spiel hat, mit Besitzer-ID. Gefiltert wird in der App.
--   * nur auf dem Server, alles in pcall, niemals bestehende Schlüssel anfassen.
--   * was eine Spielversion nicht liefert, fehlt einfach und landet in <diag missing="...">.

MartensFarmExport = {}
MartensFarmExport.VERSION = "0.4.2"
MartensFarmExport.SCHEMA = 4
MartensFarmExport.hooked = false
MartensFarmExport.moneyHooked = false
-- Finanzen: wie viele Spieltage die Mod im Speicher behält (die App liest bei jedem Save alles neu ein)
MartensFarmExport.KEEP_DAYS = 14
-- Kennung dieses Serverstarts. Nach einem Neustart zählt das Kassenbuch der Mod von vorn.
MartensFarmExport.session = nil
-- ledger[farmId][day][stat] = { amount = Summe, count = Anzahl Buchungen }
MartensFarmExport.ledger = {}

local missing = {}
local unpack = unpack or table.unpack

local function log(fmt, ...)
    print("[MartensFarmExport] " .. string.format(fmt, ...))
end

local function miss(name)
    missing[name] = true
end

local function isServer()
    return g_currentMission ~= nil and g_currentMission.getIsServer ~= nil and g_currentMission:getIsServer()
end

-- Klassischer XML-Handle (Zahl) oder XMLFile-Objekt, beides wird unterstützt.
local function writer(xmlFile)
    if type(xmlFile) == "table" and xmlFile.setString ~= nil then
        return {
            str = function(k, v) xmlFile:setString(k, tostring(v)) end,
            int = function(k, v) xmlFile:setInt(k, math.floor(tonumber(v) or 0)) end,
        }
    end
    return {
        str = function(k, v) setXMLString(xmlFile, k, tostring(v)) end,
        int = function(k, v) setXMLInt(xmlFile, k, math.floor(tonumber(v) or 0)) end,
    }
end

local function num(v)
    return string.format("%.2f", tonumber(v) or 0)
end

--- Methode sicher aufrufen. Gibt nil zurück, wenn es sie nicht gibt oder sie scheitert.
local function call(obj, fnName, ...)
    if obj == nil or type(obj[fnName]) ~= "function" then return nil end
    local args = { ... }
    local ok, v = pcall(function() return obj[fnName](obj, unpack(args)) end)
    if ok then return v end
    return nil
end

local function fillTypeName(idx)
    if type(idx) == "string" then return idx end
    if g_fillTypeManager == nil then return tostring(idx) end
    local name = call(g_fillTypeManager, "getFillTypeNameByIndex", idx)
    if type(name) == "string" then return name end
    local ft = call(g_fillTypeManager, "getFillTypeByIndex", idx)
    if ft ~= nil and type(ft.name) == "string" then return ft.name end
    return tostring(idx)
end

local function placeableName(p)
    local name = call(p, "getName")
    if type(name) == "string" then return name end
    return ""
end

local function placeableKey(p, fallback)
    if p ~= nil and p.uniqueId ~= nil then return tostring(p.uniqueId) end
    return fallback
end

local function perDay(spec)
    if spec == nil then return nil end
    local lph = tonumber(spec.litersPerHour)
    if lph ~= nil and lph > 0 then return lph * 24 end
    local lpd = tonumber(spec.litersPerDay)
    if lpd ~= nil and lpd > 0 then return lpd end
    return nil
end

--- Füllstände eines Storage-Objekts als Liste { {name, level, capacity}, ... }
local function storageFills(storage)
    local out = {}
    if storage == nil or type(storage.fillLevels) ~= "table" then return out end
    for ftIndex, level in pairs(storage.fillLevels) do
        local lvl = tonumber(level) or 0
        local cap = tonumber(call(storage, "getCapacity", ftIndex))
        if cap == nil and type(storage.capacities) == "table" then cap = tonumber(storage.capacities[ftIndex]) end
        if cap == nil then cap = tonumber(storage.capacity) end
        table.insert(out, { name = fillTypeName(ftIndex), level = lvl, capacity = cap })
    end
    table.sort(out, function(a, b) return a.name < b.name end)
    return out
end

local function writeFills(w, key, fills, kind, onlyFilled)
    local i = 0
    for _, f in ipairs(fills) do
        if not onlyFilled or f.level > 0.5 then
            local k = string.format("%s.fill(%d)", key, i)
            w.str(k .. "#fillType", f.name)
            w.str(k .. "#level", num(f.level))
            if f.capacity ~= nil then w.str(k .. "#capacity", num(f.capacity)) end
            if kind ~= nil then w.str(k .. "#kind", kind) end
            i = i + 1
        end
    end
end

local function writeGame(w, base, missionInfo)
    local k = base .. ".game"
    w.str(k .. "#mapId", missionInfo.mapId or "")
    w.str(k .. "#mapTitle", missionInfo.mapTitle or "")
    w.str(k .. "#savegameName", missionInfo.savegameName or "")
    if missionInfo.savegameIndex ~= nil then w.int(k .. "#savegameIndex", missionInfo.savegameIndex) end

    local env = g_currentMission ~= nil and g_currentMission.environment or nil
    if env == nil then miss("environment") return end
    local e = base .. ".environment"
    if env.currentDay ~= nil then w.int(e .. "#day", env.currentDay) end
    if env.currentPeriod ~= nil then w.int(e .. "#period", env.currentPeriod) end
    if env.currentDayInPeriod ~= nil then w.int(e .. "#dayInPeriod", env.currentDayInPeriod) end
    if env.daysPerPeriod ~= nil then w.int(e .. "#daysPerPeriod", env.daysPerPeriod) end
    if env.currentYear ~= nil then w.int(e .. "#year", env.currentYear) end
    if env.dayTime ~= nil then w.int(e .. "#dayTime", env.dayTime) end
end

local function writeFarms(w, base)
    local n = 0
    if g_farmManager == nil or g_farmManager.farms == nil then miss("farmManager") return 0 end
    local farms = {}
    for _, farm in pairs(g_farmManager.farms) do
        local id = tonumber(farm.farmId) or 0
        if id > 0 then table.insert(farms, farm) end
    end
    table.sort(farms, function(a, b) return a.farmId < b.farmId end)
    for _, farm in ipairs(farms) do
        local key = string.format("%s.farms.farm(%d)", base, n)
        w.int(key .. "#id", farm.farmId)
        w.str(key .. "#name", farm.name or "")
        w.str(key .. "#money", num(farm.money))
        w.str(key .. "#loan", num(farm.loan))
        if farm.color ~= nil then w.int(key .. "#color", farm.color) end
        n = n + 1
    end
    return n
end

local function animalTypeName(p)
    local idx = call(p, "getAnimalTypeIndex")
    if idx == nil then return "" end
    local sys = g_currentMission.animalSystem
    local t = sys ~= nil and call(sys, "getTypeByIndex", idx) or nil
    if t ~= nil and type(t.name) == "string" then return t.name end
    return tostring(idx)
end

--- Gesundheit (0–100) gewichtet nach Tierzahl
local function avgHealth(p)
    local clusters = call(p, "getClusters")
    if type(clusters) ~= "table" then return nil end
    local sum, count = 0, 0
    for _, c in pairs(clusters) do
        local n = tonumber(call(c, "getNumAnimals")) or tonumber(c.numAnimals) or 0
        local h = tonumber(c.health)
        if n > 0 and h ~= nil then
            sum = sum + h * n
            count = count + n
        end
    end
    if count == 0 then return nil end
    return sum / count
end

--- Verkaufswert der Tiere eines Stalls: Preis je Tier (nach Alter, Gesundheit) mal Anzahl, über alle Gruppen
local function animalValue(p)
    local clusters = call(p, "getClusters")
    if type(clusters) ~= "table" then return nil end
    local sys = g_currentMission.animalSystem
    local sum, found, total = 0, false, 0
    for _, c in pairs(clusters) do
        local n = tonumber(call(c, "getNumAnimals")) or tonumber(c.numAnimals) or 0
        total = total + n
        if n > 0 then
            local price = tonumber(call(c, "getSellPrice"))
            if price == nil and sys ~= nil and c.subTypeIndex ~= nil then
                local subType = call(sys, "getSubTypeByIndex", c.subTypeIndex)
                if subType ~= nil and subType.sellPrice ~= nil then
                    price = tonumber(call(subType.sellPrice, "get", tonumber(c.age) or 0))
                end
            end
            if price ~= nil then
                sum = sum + price * n
                found = true
            end
        end
    end
    if total == 0 then return 0 end   -- leerer Stall: Wert 0, kein Fehlen
    if not found then return nil end
    return sum
end

local function writeHusbandries(w, base)
    local hs = g_currentMission ~= nil and g_currentMission.husbandrySystem or nil
    if hs == nil or hs.placeables == nil then miss("husbandrySystem") return 0 end
    local n, withStorage = 0, 0
    for _, p in pairs(hs.placeables) do
        local key = string.format("%s.husbandries.husbandry(%d)", base, n)
        w.str(key .. "#key", placeableKey(p, "pen" .. n))
        w.int(key .. "#farmId", tonumber(call(p, "getOwnerFarmId")) or 0)
        w.str(key .. "#name", placeableName(p))
        w.str(key .. "#animalType", animalTypeName(p))
        w.int(key .. "#animals", tonumber(call(p, "getNumOfAnimals")) or 0)
        local maxN = tonumber(call(p, "getMaxNumOfAnimals"))
        if maxN ~= nil then w.int(key .. "#maxAnimals", maxN) end

        local prod = tonumber(call(p, "getGlobalProductionFactor"))
        if prod ~= nil then w.str(key .. "#productivity", num(prod)) else miss("productivity") end
        local health = avgHealth(p)
        if health ~= nil then w.str(key .. "#health", num(health)) end
        -- ab 0.4: Verkaufswert aller Tiere im Stall (für die Vermögensliste)
        local value = animalValue(p)
        if value ~= nil then w.str(key .. "#animalValue", num(value)) else miss("animalValue") end

        -- Futter: eigene Füllstände je Sorte
        local food = p.spec_husbandryFood
        local fills = {}
        if food ~= nil and type(food.fillLevels) == "table" then
            for ftIndex, level in pairs(food.fillLevels) do
                table.insert(fills, { name = fillTypeName(ftIndex), level = tonumber(level) or 0 })
            end
            table.sort(fills, function(a, b) return a.name < b.name end)
            local cap = tonumber(call(p, "getFoodCapacity")) or tonumber(food.capacity)
            if cap ~= nil then w.str(key .. "#foodCapacity", num(cap)) end
            local fpd = perDay(food)
            if fpd ~= nil then w.str(key .. "#foodPerDay", num(fpd)) end
        end

        local water = p.spec_husbandryWater
        if water ~= nil then
            local auto = water.automaticWaterSupply
            if auto == nil then auto = water.isAutomatic end
            if auto ~= nil then w.str(key .. "#waterAuto", auto and "true" or "false") end
            local wpd = perDay(water)
            if wpd ~= nil then w.str(key .. "#waterPerDay", num(wpd)) end
        end
        local straw = p.spec_husbandryStraw
        if straw ~= nil then
            local spd = perDay(straw)
            if spd ~= nil then w.str(key .. "#strawPerDay", num(spd)) end
        end

        writeFills(w, key .. ".food", fills, nil, false)

        -- Stall-Lager: Wasser, Stroh, Milch, Gülle, Mist … mit Kapazität
        local storage = p.spec_husbandry ~= nil and p.spec_husbandry.storage or nil
        if storage ~= nil then
            writeFills(w, key .. ".storage", storageFills(storage), nil, false)
            withStorage = withStorage + 1
        end
        n = n + 1
    end
    -- Weiden haben kein Stall-Lager. Melden nur, wenn es nirgends eins gibt.
    if n > 0 and withStorage == 0 then miss("husbandryStorage") end
    return n
end

--- Art eines Lagers aus dem Namen der Spezialisierung (spec_silo, spec_productionPoint …)
local KIND_RANK = { production = 4, silo = 3, manure = 2, other = 1 }

local function kindFromSpec(specName)
    local s = string.lower(specName)
    if string.find(s, "production", 1, true) then return "production" end
    if string.find(s, "manure", 1, true) then return "manure" end
    if string.find(s, "silo", 1, true) then return "silo" end
    return "other"
end

--- Storage-Objekte in einer Spezialisierung finden (storage, storages, productionPoint.storage)
local function collectStorages(spec, out)
    if type(spec) ~= "table" then return end
    local function add(s)
        if type(s) == "table" and type(s.fillLevels) == "table" then table.insert(out, s) end
    end
    add(spec.storage)
    if type(spec.storages) == "table" then
        for k, v in pairs(spec.storages) do
            add(v)
            add(k)
        end
    end
    if type(spec.productionPoint) == "table" then add(spec.productionPoint.storage) end
    if type(spec.manureHeap) == "table" then add(spec.manureHeap) end
end

--- Lager über die Gebäude suchen. So kennen wir Name, Art und einen festen Schlüssel.
--- Ställe lassen wir aus, deren Lager stehen schon bei den Tieren.
local function writeStorages(w, base)
    local ps = g_currentMission ~= nil and g_currentMission.placeableSystem or nil
    if ps == nil or type(ps.placeables) ~= "table" then miss("placeableSystem") return 0 end

    local seen, groups = {}, {}
    for idx, p in pairs(ps.placeables) do
        if type(p) == "table" then
            local isPen = false
            local found = {}
            for k, v in pairs(p) do
                if type(k) == "string" and string.sub(k, 1, 5) == "spec_" and type(v) == "table" then
                    if string.sub(k, 1, 14) == "spec_husbandry" then isPen = true end
                    local list = {}
                    collectStorages(v, list)
                    for _, st in ipairs(list) do table.insert(found, { storage = st, kind = kindFromSpec(k) }) end
                end
            end
            for _, f in ipairs(found) do
                local st = f.storage
                if not seen[st] then
                    seen[st] = true
                    if not isPen then
                        local key = placeableKey(p, "placeable" .. tostring(p.id or idx))
                        local g = groups[key]
                        if g == nil then
                            g = { placeable = p, kind = f.kind, fills = {} }
                            groups[key] = g
                        elseif KIND_RANK[f.kind] > KIND_RANK[g.kind] then
                            g.kind = f.kind
                        end
                        for _, fill in ipairs(storageFills(st)) do
                            local e = g.fills[fill.name]
                            if e == nil then
                                g.fills[fill.name] = { name = fill.name, level = fill.level, capacity = fill.capacity }
                            else
                                e.level = e.level + fill.level
                                if fill.capacity ~= nil then e.capacity = (e.capacity or 0) + fill.capacity end
                            end
                        end
                    end
                end
            end
        end
    end

    local order = {}
    for key, g in pairs(groups) do
        local farmId = tonumber(call(g.placeable, "getOwnerFarmId")) or 0
        local hasContent = false
        for _, f in pairs(g.fills) do
            if f.level > 0.5 then hasContent = true break end
        end
        -- Leere Lager ohne Besitzer lassen wir weg, sonst wird die Datei unnötig groß
        if farmId > 0 or hasContent then
            g.farmId = farmId
            table.insert(order, key)
        end
    end
    table.sort(order)

    local n = 0
    for _, key in ipairs(order) do
        local g = groups[key]
        local fills = {}
        for _, f in pairs(g.fills) do table.insert(fills, f) end
        table.sort(fills, function(a, b) return a.name < b.name end)
        local k = string.format("%s.storages.storage(%d)", base, n)
        w.str(k .. "#key", key)
        w.int(k .. "#farmId", g.farmId)
        w.str(k .. "#name", placeableName(g.placeable))
        w.str(k .. "#kind", g.kind)
        writeFills(w, k, fills, nil, true)
        n = n + 1
    end

    -- Lager im Spiel, die zu keinem Gebäude gefunden wurden und Inhalt haben → nur melden
    local sys = g_currentMission.storageSystem
    local list = sys ~= nil and (call(sys, "getStorages") or sys.storages) or nil
    if type(list) == "table" then
        for k, v in pairs(list) do
            local st = (type(v) == "table" and v.fillLevels ~= nil) and v or ((type(k) == "table" and k.fillLevels ~= nil) and k or nil)
            if st ~= nil and not seen[st] then
                for _, lvl in pairs(st.fillLevels) do
                    if (tonumber(lvl) or 0) > 0.5 then miss("unassignedStorages") break end
                end
            end
        end
    end
    return n
end

local function currentDay()
    local env = g_currentMission ~= nil and g_currentMission.environment or nil
    return env ~= nil and tonumber(env.currentDay) or 0
end

--- Name der Finanz-Statistik einer Geldbewegung (newVehiclesCost, purchaseFuel, harvestIncome …)
--- plus interne Kennung und Titel der Geldart, damit wir sehen, was LS25 bei allgemeinen Arten wie "expenses" schickt
local typeNameCache = setmetatable({}, { __mode = "k" })

--- Diagnose: wie sieht die Geldart roh aus? Lua-Typ plus die einfachen Felder (Zahl, Text, Wahrheitswert)
local function describeMoneyType(moneyType)
    local t = type(moneyType)
    if t ~= "table" then return t .. "=" .. tostring(moneyType) end
    local parts = {}
    for k, v in pairs(moneyType) do
        local tv = type(v)
        if tv == "string" or tv == "number" or tv == "boolean" then
            table.insert(parts, tostring(k) .. "=" .. tostring(v))
        end
    end
    table.sort(parts)
    local mt = getmetatable(moneyType)
    if mt ~= nil then table.insert(parts, "meta") end
    if #parts == 0 then return "table{}" end
    return "table{" .. table.concat(parts, ";", 1, math.min(#parts, 12)) .. "}"
end

local function moneyTypeInfo(moneyType)
    local stat, typeId, title = "other", nil, nil
    if type(moneyType) == "table" then
        if type(moneyType.statistic) == "string" and moneyType.statistic ~= "" then
            stat = moneyType.statistic
        elseif type(moneyType.name) == "string" and moneyType.name ~= "" then
            stat = moneyType.name
        elseif moneyType.id ~= nil then
            stat = "type" .. tostring(moneyType.id)
        end
        if moneyType.id ~= nil then typeId = tostring(moneyType.id) end
        if type(moneyType.title) == "string" then title = moneyType.title end
        -- Name der Konstante suchen (MoneyType.PURCHASE_FUEL …), falls es die Tabelle gibt
        local cached = typeNameCache[moneyType]
        if cached == nil then
            cached = false
            if type(MoneyType) == "table" then
                for k, v in pairs(MoneyType) do
                    if v == moneyType and type(k) == "string" then cached = k break end
                end
            end
            typeNameCache[moneyType] = cached
        end
        if cached then typeId = cached .. (typeId and ("#" .. typeId) or "") end
    elseif type(moneyType) == "string" and moneyType ~= "" then
        stat = moneyType
    elseif type(moneyType) == "number" then
        stat = "type" .. tostring(moneyType)
        typeId = tostring(moneyType)
    end
    return stat, typeId, title
end

--- Hängt hinter g_currentMission:addMoney(amount, farmId, moneyType, ...).
--- Zählt jede Geldbewegung je Hof, Spieltag und Art mit. Verändert nichts am Spiel.
function MartensFarmExport.onAddMoney(_, amount, farmId, moneyType)
    if not isServer() then return end
    local ok, err = pcall(function()
        local a = tonumber(amount)
        local f = tonumber(farmId) or 0
        if a == nil or a == 0 or f < 1 then return end
        local day = currentDay()
        local stat, typeId, title = moneyTypeInfo(moneyType)
        local byFarm = MartensFarmExport.ledger[f]
        if byFarm == nil then byFarm = {} MartensFarmExport.ledger[f] = byFarm end
        local byDay = byFarm[day]
        if byDay == nil then byDay = {} byFarm[day] = byDay end
        local e = byDay[stat]
        if e == nil then e = { amount = 0, count = 0 } byDay[stat] = e end
        if typeId ~= nil then e.typeId = typeId end
        if e.dump == nil then
            e.dump = describeMoneyType(moneyType)
            log("Geldart %s (Hof %d): %s", stat, f, e.dump)
        end
        if title ~= nil then e.title = title end
        e.amount = e.amount + a
        e.count = e.count + 1
    end)
    if not ok then log("Finanzen: %s", tostring(err)) end
end

local function writeFinances(w, base)
    if not MartensFarmExport.moneyHooked then miss("moneyHook") return 0 end
    local k = base .. ".finances"
    w.str(k .. "#session", MartensFarmExport.session or "")
    w.int(k .. "#keepDays", MartensFarmExport.KEEP_DAYS)
    local today = currentDay()
    local farmIds = {}
    for farmId in pairs(MartensFarmExport.ledger) do table.insert(farmIds, farmId) end
    table.sort(farmIds)
    local n = 0
    for _, farmId in ipairs(farmIds) do
        local byFarm = MartensFarmExport.ledger[farmId]
        local days = {}
        for day in pairs(byFarm) do
            if day < today - MartensFarmExport.KEEP_DAYS then
                byFarm[day] = nil   -- alte Tage aufräumen
            else
                table.insert(days, day)
            end
        end
        table.sort(days)
        for _, day in ipairs(days) do
            local dk = string.format("%s.day(%d)", k, n)
            w.int(dk .. "#farmId", farmId)
            w.int(dk .. "#day", day)
            local stats = {}
            for stat in pairs(byFarm[day]) do table.insert(stats, stat) end
            table.sort(stats)
            for i, stat in ipairs(stats) do
                local e = byFarm[day][stat]
                local sk = string.format("%s.stat(%d)", dk, i - 1)
                w.str(sk .. "#name", stat)
                w.str(sk .. "#amount", num(e.amount))
                w.int(sk .. "#count", e.count)
                if e.typeId ~= nil then w.str(sk .. "#typeId", e.typeId) end
                if e.dump ~= nil then w.str(sk .. "#raw", string.sub(e.dump, 1, 250)) end
                if e.title ~= nil then
                    w.str(sk .. "#title", e.title)
                    -- Übersetzung (Sprache des Servers), wenn es den Text gibt
                    if g_i18n ~= nil then
                        local okT, txt = pcall(function() return g_i18n:getText(e.title) end)
                        if okT and type(txt) == "string" and txt ~= "" and txt ~= e.title then w.str(sk .. "#text", txt) end
                    end
                end
            end
            n = n + 1
        end
    end

    return n
end

-- ---------------------------------------------------------------------------------------------
-- Ab 0.4 (Schema 4): Werte für die Vermögensliste der App
-- ---------------------------------------------------------------------------------------------

--- Höfe, die es im Spiel wirklich gibt (g_farmManager). Map-/NPC-Besitzer wie Hof 15 stehen dort nicht drin,
--- deren Fahrzeuge, Gebäude und Felder lassen wir weg (sonst kommen tausende Zäune, Deko und Map-Gebäude mit).
local function playerFarms()
    local set = {}
    if g_farmManager ~= nil and type(g_farmManager.farms) == "table" then
        for _, farm in pairs(g_farmManager.farms) do
            local id = tonumber(farm.farmId) or 0
            if id > 0 then set[id] = true end
        end
    end
    return set
end

local function vehicleState(v)
    local st = v.propertyState
    if st == nil then return "" end
    if type(VehiclePropertyState) == "table" then
        for name, val in pairs(VehiclePropertyState) do
            if val == st and type(name) == "string" then return name end
        end
    end
    return tostring(st)
end

--- Fahrzeuge der Höfe mit Zeitwert (das, was der Händler beim Verkauf zahlt)
local function writeVehicles(w, base)
    local vs = g_currentMission ~= nil and g_currentMission.vehicleSystem or nil
    local list = vs ~= nil and vs.vehicles or nil
    if type(list) ~= "table" then miss("vehicleSystem") return 0 end
    local rows = {}
    local farms = playerFarms()
    for _, v in pairs(list) do
        if type(v) == "table" then
            local farmId = tonumber(call(v, "getOwnerFarmId")) or 0
            local id = v.uniqueId or call(v, "getUniqueId")
            if farms[farmId] and id ~= nil then
                table.insert(rows, { id = tostring(id), farmId = farmId, v = v })
            end
        end
    end
    table.sort(rows, function(a, b) return a.id < b.id end)
    local n, noValue = 0, false
    for _, r in ipairs(rows) do
        local k = string.format("%s.vehicles.vehicle(%d)", base, n)
        w.str(k .. "#id", r.id)
        w.int(k .. "#farmId", r.farmId)
        w.str(k .. "#state", vehicleState(r.v))
        local price = tonumber(call(r.v, "getPrice")) or tonumber(r.v.price)
        if price ~= nil then w.str(k .. "#price", num(price)) end
        local value = tonumber(call(r.v, "getSellPrice"))
        if value ~= nil then w.str(k .. "#value", num(value)) else noValue = true end
        n = n + 1
    end
    -- Abschnitt immer schreiben (auch leer), damit die App sieht, dass die Mod ihn liefert
    w.int(base .. ".vehicles#count", n)
    if noValue then miss("vehicleValue") end
    return n
end

--- Eigene Farmlands mit Kaufpreis und Fläche
local function writeFarmlands(w, base)
    local fm = g_farmlandManager
    if fm == nil or type(fm.farmlands) ~= "table" then miss("farmlandManager") return 0 end
    local ids = {}
    for id in pairs(fm.farmlands) do
        if type(id) == "number" then table.insert(ids, id) end
    end
    table.sort(ids)
    local farms = playerFarms()
    local n = 0
    for _, id in ipairs(ids) do
        local f = fm.farmlands[id]
        local owner = tonumber(call(fm, "getFarmlandOwner", id)) or 0
        if farms[owner] and type(f) == "table" then
            local k = string.format("%s.farmlands.farmland(%d)", base, n)
            w.int(k .. "#id", id)
            w.int(k .. "#farmId", owner)
            if f.price ~= nil then w.str(k .. "#price", num(f.price)) end
            if f.areaInHa ~= nil then w.str(k .. "#area", string.format("%.3f", tonumber(f.areaInHa) or 0)) end
            n = n + 1
        end
    end
    -- Abschnitt immer schreiben (auch leer), damit die App sieht, dass die Mod ihn liefert
    w.int(base .. ".farmlands#count", n)
    return n
end

--- Gebäude der Höfe (Ställe, Silos, Produktionen, Hallen …) mit Verkaufswert
local function writePlaceables(w, base)
    local ps = g_currentMission ~= nil and g_currentMission.placeableSystem or nil
    if ps == nil or type(ps.placeables) ~= "table" then miss("placeableSystem") return 0 end
    local rows = {}
    local farms = playerFarms()
    for idx, p in pairs(ps.placeables) do
        if type(p) == "table" then
            local farmId = tonumber(call(p, "getOwnerFarmId")) or 0
            if farms[farmId] then
                local value = tonumber(call(p, "getSellPrice"))
                local price = tonumber(call(p, "getPrice")) or tonumber(p.price)
                if (value or 0) > 0 or (price or 0) > 0 then
                    table.insert(rows, { key = placeableKey(p, "placeable" .. tostring(p.id or idx)), farmId = farmId, p = p, value = value, price = price })
                end
            end
        end
    end
    table.sort(rows, function(a, b) return a.key < b.key end)
    local n = 0
    for _, r in ipairs(rows) do
        local k = string.format("%s.placeables.placeable(%d)", base, n)
        w.str(k .. "#key", r.key)
        w.int(k .. "#farmId", r.farmId)
        w.str(k .. "#name", placeableName(r.p))
        if r.price ~= nil then w.str(k .. "#price", num(r.price)) end
        if r.value ~= nil then w.str(k .. "#value", num(r.value)) end
        n = n + 1
    end
    -- Abschnitt immer schreiben (auch leer), damit die App sieht, dass die Mod ihn liefert
    w.int(base .. ".placeables#count", n)
    return n
end

--- Bester Preis je Liter über alle Verkaufsstellen (so viel bringt die Ware gerade höchstens)
local function bestPrices()
    local best = {}
    local ps = g_currentMission ~= nil and g_currentMission.placeableSystem or nil
    if ps == nil or type(ps.placeables) ~= "table" then return best end
    for _, p in pairs(ps.placeables) do
        local spec = type(p) == "table" and p.spec_sellingStation or nil
        local station = spec ~= nil and spec.sellingStation or nil
        if station ~= nil and type(station.acceptedFillTypes) == "table" then
            for ftIndex, accepted in pairs(station.acceptedFillTypes) do
                if accepted then
                    local price = tonumber(call(station, "getEffectiveFillTypePrice", ftIndex))
                    if price ~= nil and price > 0 and (best[ftIndex] == nil or price > best[ftIndex]) then
                        best[ftIndex] = price
                    end
                end
            end
        end
    end
    return best
end

--- Preise je Liter für alle Waren, die irgendwo auf einem Hof liegen
local function writePrices(w, base)
    if g_fillTypeManager == nil then miss("fillTypeManager") return 0 end
    local wanted = {}
    local function want(storage)
        if type(storage) == "table" and type(storage.fillLevels) == "table" then
            for ftIndex, level in pairs(storage.fillLevels) do
                if (tonumber(level) or 0) > 0.5 then wanted[ftIndex] = true end
            end
        end
    end
    local ps = g_currentMission.placeableSystem
    local farms = playerFarms()
    if ps ~= nil and type(ps.placeables) == "table" then
        for _, p in pairs(ps.placeables) do
            if type(p) == "table" and farms[tonumber(call(p, "getOwnerFarmId")) or 0] then
                for k, v in pairs(p) do
                    if type(k) == "string" and string.sub(k, 1, 5) == "spec_" and type(v) == "table" then
                        local list = {}
                        collectStorages(v, list)
                        for _, st in ipairs(list) do want(st) end
                        if type(v.storage) == "table" then want(v.storage) end
                    end
                end
            end
        end
    end
    local best = {}
    local okBest, res = pcall(bestPrices)
    if okBest then best = res else miss("sellingStations") end
    local em = g_currentMission.economyManager
    local ids = {}
    for ftIndex in pairs(wanted) do
        if type(ftIndex) == "number" then table.insert(ids, ftIndex) end
    end
    table.sort(ids)
    local n = 0
    for _, ftIndex in ipairs(ids) do
        local ft = call(g_fillTypeManager, "getFillTypeByIndex", ftIndex)
        local k = string.format("%s.prices.price(%d)", base, n)
        w.str(k .. "#fillType", fillTypeName(ftIndex))
        local perLiter = em ~= nil and tonumber(call(em, "getPricePerLiter", ftIndex)) or nil
        if perLiter ~= nil then w.str(k .. "#perLiter", string.format("%.5f", perLiter)) end
        if ft ~= nil and ft.pricePerLiter ~= nil then w.str(k .. "#basePerLiter", string.format("%.5f", tonumber(ft.pricePerLiter) or 0)) end
        if best[ftIndex] ~= nil then w.str(k .. "#bestPerLiter", string.format("%.5f", best[ftIndex])) end
        n = n + 1
    end
    -- Abschnitt immer schreiben (auch leer), damit die App sieht, dass die Mod ihn liefert
    w.int(base .. ".prices#count", n)
    return n
end

function MartensFarmExport.writeBlock(xmlFile, rootKey, missionInfo)
    missing = {}
    local w = writer(xmlFile)
    local base = rootKey .. ".martensFarm"
    local counts = {}

    w.int(base .. "#schema", MartensFarmExport.SCHEMA)
    w.str(base .. "#modVersion", MartensFarmExport.VERSION)
    w.str(base .. "#writtenAt", getDate("%Y-%m-%d %H:%M:%S"))

    -- Jeder Teil einzeln abgesichert: scheitert einer, kommen die anderen trotzdem
    local parts = {
        { "game", function() writeGame(w, base, missionInfo or {}) return 1 end },
        { "farms", function() return writeFarms(w, base) end },
        { "husbandries", function() return writeHusbandries(w, base) end },
        { "storages", function() return writeStorages(w, base) end },
        { "finances", function() return writeFinances(w, base) end },
        { "vehicles", function() return writeVehicles(w, base) end },
        { "farmlands", function() return writeFarmlands(w, base) end },
        { "placeables", function() return writePlaceables(w, base) end },
        { "prices", function() return writePrices(w, base) end },
    }
    for _, part in ipairs(parts) do
        local ok, res = pcall(part[2])
        if ok then
            counts[part[1]] = res or 0
        else
            counts[part[1]] = 0
            miss(part[1] .. "-error")
            log("Teil %s fehlgeschlagen: %s", part[1], tostring(res))
        end
    end

    local names = {}
    for name in pairs(missing) do table.insert(names, name) end
    table.sort(names)
    if #names > 0 then w.str(base .. ".diag#missing", table.concat(names, ",")) end
    return counts
end

function MartensFarmExport.onCareerSaved(missionInfo)
    if not isServer() then return end
    local xmlFile = missionInfo ~= nil and missionInfo.xmlFile or nil
    if xmlFile == nil or xmlFile == 0 then
        log("Kein offenes careerSavegame.xml beim Speichern gefunden, nichts geschrieben.")
        return
    end
    local ok, counts = pcall(MartensFarmExport.writeBlock, xmlFile, missionInfo.xmlKey or "careerSavegame", missionInfo)
    if ok then
        log("Block <martensFarm> geschrieben: %d Höfe, %d Ställe, %d Lager, %d Finanz-Tage, %d Fahrzeuge, %d Farmlands, %d Gebäude, %d Preise.",
            counts.farms or 0, counts.husbandries or 0, counts.storages or 0, counts.finances or 0,
            counts.vehicles or 0, counts.farmlands or 0, counts.placeables or 0, counts.prices or 0)
    else
        log("Fehler beim Schreiben: %s", tostring(counts))
    end
end

function MartensFarmExport:loadMap()
    if MartensFarmExport.hooked then return end
    if FSCareerMissionInfo == nil or FSCareerMissionInfo.saveToXMLFile == nil then
        log("FSCareerMissionInfo.saveToXMLFile nicht gefunden, Export inaktiv.")
        return
    end
    FSCareerMissionInfo.saveToXMLFile = Utils.appendedFunction(FSCareerMissionInfo.saveToXMLFile, MartensFarmExport.onCareerSaved)
    MartensFarmExport.hooked = true

    -- Geldbewegungen mitzählen. addMoney gibt es am Spiel-Objekt (Klasse FSBaseMission).
    MartensFarmExport.session = getDate("%Y%m%d%H%M%S")
    if FSBaseMission ~= nil and type(FSBaseMission.addMoney) == "function" then
        FSBaseMission.addMoney = Utils.appendedFunction(FSBaseMission.addMoney, MartensFarmExport.onAddMoney)
        MartensFarmExport.moneyHooked = true
        -- Falls das Spiel-Objekt die Funktion schon als eigenes Feld hat, auch dort einhängen
        if g_currentMission ~= nil and rawget(g_currentMission, "addMoney") ~= nil then
            g_currentMission.addMoney = Utils.appendedFunction(g_currentMission.addMoney, MartensFarmExport.onAddMoney)
        end
    else
        log("FSBaseMission.addMoney nicht gefunden, Finanzen werden nicht mitgezählt.")
    end
    log("Version %s geladen (Server: %s).", MartensFarmExport.VERSION, tostring(isServer()))
end

addModEventListener(MartensFarmExport)
