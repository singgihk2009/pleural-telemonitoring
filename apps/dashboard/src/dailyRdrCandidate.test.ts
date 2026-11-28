/// <reference types="node" />
import { readFileSync } from 'node:fs'
import { expect, test } from 'vitest'
import { parsePacket } from './instrument'

test('RDR review candidate preserves source order and options and stays blocked', () => {
  const root = new URL('../../../', import.meta.url)
  const raw = readFileSync(new URL('docs/research/pr20/daily-assessment.candidate.DO-NOT-PUBLISH.json', root), 'utf8')
  const {definition,evidence} = JSON.parse(raw)
  expect(definition.questions.map(({code}: {code:string})=>code)).toEqual(['Q01','Q02','Q03','Q04','Q05','Q06','Q07','Q08'])
  const question = (index:number) => definition.questions[index]
  expect(question(1).options).toEqual([
    {value:'NONE',label:'Tidak'}, {value:'MILD_MODERATE',label:'Ringan-sedang'}, {value:'SEVERE',label:'Hebat'},
  ])
  for (const index of [0,2,3,4,5,6,7]) expect(question(index).options.map(({value}: {value:string})=>value)).toEqual(['NO','YES'])
  expect(question(7).label).toBe('Apakah bekas tusukan terasa nyeri, rembes, atau bengkak?')
  expect(evidence.questions.Q06.definition).toContain('suhu > 37.5°C')
  expect(evidence.questions.Q07.definition).toContain('dari hari sebelumnya')
  expect(()=>parsePacket(raw)).toThrow()
  definition.version='SYNTHETIC_CHECK'
  expect(()=>parsePacket(JSON.stringify({definition,evidence}))).toThrow()
})
